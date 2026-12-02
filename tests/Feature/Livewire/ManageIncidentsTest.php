<?php

use App\Enums\IncidentStatus;
use App\Enums\RoleName;
use App\Livewire\ManageIncidents;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->admin = userWithRole(RoleName::Admin);
    $this->manager = userWithRole(RoleName::SpaceManager);
    $this->member = userWithRole(RoleName::Member);

    $this->space = Space::factory()->create(['name' => 'Planta Baja', 'manager_id' => $this->manager->id]);
    $this->room = Resource::factory()->for($this->space)->create(['name' => 'Sala Azul']);
    $this->foreignRoom = Resource::factory()->for(Space::factory()->create(['name' => 'Planta Alta']))->create(['name' => 'Sala Ajena']);

    // Una del usuario en un recurso del responsable y otra de otro usuario en un recurso ajeno.
    $this->own = Incident::factory()->for($this->member, 'user')->for($this->room, 'resource')
        ->create(['title' => 'Proyector roto', 'description' => 'No enciende desde ayer.']);
    $this->foreign = Incident::factory()->for(userWithRole(RoleName::Member), 'user')->for($this->foreignRoom, 'resource')
        ->create(['title' => 'Silla coja', 'description' => 'Una pata está suelta.']);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

function incidentsAs(User $user)
{
    return Livewire::actingAs($user)->test(ManageIncidents::class);
}

/**
 * El formulario de alta relleno con datos válidos sobre la Sala Azul.
 */
function newIncidentForm($test, User $user, array $overrides = [])
{
    return incidentsAs($user)->call('create')->set([
        'resourceId' => (string) $test->room->id,
        'title' => 'Enchufe sin corriente',
        'description' => 'El enchufe junto a la ventana no da corriente.',
        ...$overrides,
    ]);
}

describe('list', function () {
    test('a member sees only their incidents', function () {
        incidentsAs($this->member)
            ->assertSee('Proyector roto')
            ->assertDontSee('Silla coja');
    });

    test('a manager sees the incidents of their resources but not the foreign ones', function () {
        $ownByManager = Incident::factory()->for($this->manager, 'user')->for($this->foreignRoom, 'resource')->create(['title' => 'Abierta por el responsable']);

        incidentsAs($this->manager)
            ->assertSee('Proyector roto')
            ->assertSee($ownByManager->title)
            ->assertDontSee('Silla coja');
    });

    test('reception and the administrator see every incident', function (RoleName $role) {
        incidentsAs(userWithRole($role))
            ->assertSee('Proyector roto')
            ->assertSee('Silla coja');
    })->with([
        'recepción' => RoleName::Reception,
        'administrador' => RoleName::Admin,
    ]);

    test('shows resource, space, author and status and links to the detail', function () {
        incidentsAs($this->admin)
            ->assertSee('Planta Baja · Sala Azul')
            ->assertSee($this->member->name)
            ->assertSee(IncidentStatus::Open->label())
            ->assertSee(route('incidents.show', $this->own));
    });

    test('filters by status and goes back to page 1', function () {
        Incident::factory()->resolved()->for($this->member, 'user')->for($this->room, 'resource')->create(['title' => 'Luz arreglada']);

        incidentsAs($this->member)
            ->set('statusFilter', IncidentStatus::Resolved->value)
            ->assertSee('Luz arreglada')
            ->assertDontSee('Proyector roto')
            ->assertSet('paginators.page', 1);
    });

    test('an unknown status in the filter shows every incident instead of failing', function () {
        incidentsAs($this->admin)
            ->set('statusFilter', 'inventado')
            ->assertSee('Proyector roto')
            ->assertSee('Silla coja');
    });

    test('the list is paginated', function () {
        Incident::factory()->count(11)->for($this->member, 'user')->for($this->room, 'resource')->create();

        expect(incidentsAs($this->member)->get('incidents')->total())->toBe(12)
            ->and(incidentsAs($this->member)->get('incidents')->count())->toBe(10);
    });

    test('the page opens through its route without N+1 queries', function () {
        Model::preventLazyLoading();

        $this->actingAs($this->manager)
            ->get(route('incidents.index'))
            ->assertOk()
            ->assertSeeLivewire(ManageIncidents::class);
    });

    test('the navigation links to the incidents for whoever can open one', function () {
        $this->actingAs($this->member)->get(route('home'))->assertSee(route('incidents.index'));
        $this->actingAs(userWithRole(RoleName::Accountant))->get(route('home'))->assertDontSee(route('incidents.index'));
    });
});

describe('create', function () {
    test('a member opens an incident: they are the author and it starts open', function () {
        newIncidentForm($this, $this->member)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('Enchufe sin corriente');

        $incident = Incident::where('title', 'Enchufe sin corriente')->firstOrFail();

        expect($incident->user_id)->toBe($this->member->id)
            ->and($incident->resource_id)->toBe($this->room->id)
            ->and($incident->status)->toBe(IncidentStatus::Open)
            ->and($incident->resolved_at)->toBeNull();
    });

    test('the new incident appears in the list of the manager of the resource', function () {
        newIncidentForm($this, $this->member)->call('save');

        incidentsAs($this->manager)->assertSee('Enchufe sin corriente');
    });

    test('rejects invalid data with messages in Spanish and creates nothing', function (array $data, string $field, string $message) {
        $component = newIncidentForm($this, $this->member, $data)
            ->call('save')
            ->assertHasErrors($field)
            ->assertSet('showForm', true);

        expect($component->errors()->first($field))->toBe($message)
            ->and(Incident::count())->toBe(2);
    })->with([
        'sin recurso' => [['resourceId' => ''], 'resourceId', 'Elige el recurso afectado.'],
        'recurso que no existe' => [['resourceId' => '999999'], 'resourceId', 'El recurso no existe o no está disponible.'],
        'sin título' => [['title' => ''], 'title', 'El título es obligatorio.'],
        'título corto' => [['title' => 'Mal'], 'title', 'El título debe tener al menos 5 caracteres.'],
        // Auditoría (parte 7): se valida el texto ya recortado, como se guarda.
        'título corto rodeado de espacios' => [['title' => '   Mal   '], 'title', 'El título debe tener al menos 5 caracteres.'],
        'descripción corta rodeada de espacios' => [['description' => '     Roto     '], 'description', 'La descripción debe tener al menos 10 caracteres.'],
        'título largo' => [['title' => str_repeat('a', 256)], 'title', 'El título no puede superar los 255 caracteres.'],
        'sin descripción' => [['description' => ''], 'description', 'Describe qué ha pasado.'],
        'descripción corta' => [['description' => 'Roto'], 'description', 'La descripción debe tener al menos 10 caracteres.'],
        'descripción larga' => [['description' => str_repeat('a', 5001)], 'description', 'La descripción no puede superar los 5000 caracteres.'],
    ]);

    test('an inactive resource cannot be chosen', function () {
        $this->room->update(['active' => false]);

        $component = newIncidentForm($this, $this->member)
            ->call('save')
            ->assertHasErrors('resourceId');

        expect($component->errors()->first('resourceId'))->toBe('El recurso no existe o no está disponible.');
    });

    test('the author and the status never come from the browser', function () {
        newIncidentForm($this, $this->member, ['status' => IncidentStatus::Closed->value])->call('save');

        $incident = Incident::where('title', 'Enchufe sin corriente')->firstOrFail();

        expect($incident->status)->toBe(IncidentStatus::Open)
            ->and($incident->user_id)->toBe($this->member->id);
    });

    test('validates each field when leaving it', function () {
        incidentsAs($this->member)
            ->call('create')
            ->set('title', 'Mal')
            ->assertHasErrors('title')
            ->set('title', 'Ahora sí vale')
            ->assertHasNoErrors('title');
    });

    test('the accountant cannot enter or open an incident', function () {
        $accountant = userWithRole(RoleName::Accountant);

        $this->actingAs($accountant)->get(route('incidents.index'))->assertForbidden();
        incidentsAs($accountant)->call('create')->assertForbidden();
    });
});

describe('edit', function () {
    test('the manager of the resource changes the status and the text', function () {
        incidentsAs($this->manager)
            ->call('edit', $this->own->id)
            ->assertSet('status', IncidentStatus::Open->value)
            ->set('title', 'Proyector roto en Sala Azul')
            ->set('status', IncidentStatus::InProgress->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(__('Incidencia actualizada.'));

        $this->own->refresh();

        expect($this->own->title)->toBe('Proyector roto en Sala Azul')
            ->and($this->own->status)->toBe(IncidentStatus::InProgress);
    });

    test('resolving sets the date, closing keeps it and reopening clears it', function () {
        $component = incidentsAs($this->admin)->call('edit', $this->own->id)
            ->set('status', IncidentStatus::Resolved->value)->call('save');

        expect($this->own->fresh()->resolved_at)->not->toBeNull();

        $component->call('edit', $this->own->id)->set('status', IncidentStatus::InProgress->value)->call('save');
        expect($this->own->fresh()->resolved_at)->toBeNull();

        $component->call('edit', $this->own->id)->set('status', IncidentStatus::Resolved->value)->call('save');
        $resolvedAt = $this->own->fresh()->resolved_at;

        $component->call('edit', $this->own->id)->set('status', IncidentStatus::Closed->value)->call('save');
        expect($this->own->fresh()->resolved_at?->toDateTimeString())->toBe($resolvedAt?->toDateTimeString())
            ->and($this->own->fresh()->status)->toBe(IncidentStatus::Closed);
    });

    test('a closed incident cannot be reopened', function () {
        $this->own->update(['status' => IncidentStatus::Closed]);

        $component = incidentsAs($this->admin)
            ->call('edit', $this->own->id)
            ->set('status', IncidentStatus::Open->value)
            ->call('save')
            ->assertHasErrors('status');

        expect($component->errors()->first('status'))->toBe('Una incidencia cerrada no puede pasar a abierta.')
            ->and($this->own->fresh()->status)->toBe(IncidentStatus::Closed);
    });

    test('the form offers only the current status and the valid next ones', function () {
        $this->own->update(['status' => IncidentStatus::Resolved]);

        incidentsAs($this->admin)
            ->call('edit', $this->own->id)
            ->assertViewHas('nextStatuses', [
                'resolved' => IncidentStatus::Resolved->label(),
                'in_progress' => IncidentStatus::InProgress->label(),
                'closed' => IncidentStatus::Closed->label(),
            ]);
    });

    test('an unknown status is rejected', function () {
        incidentsAs($this->admin)
            ->call('edit', $this->own->id)
            ->set('status', 'inventado')
            ->call('save')
            ->assertHasErrors('status');
    });

    test('the author cannot manage their own incident', function () {
        incidentsAs($this->member)
            ->assertDontSeeHtml('wire:click="edit(')
            ->call('edit', $this->own->id)
            ->assertForbidden();
    });

    test('a manager cannot manage an incident of a foreign resource', function () {
        incidentsAs($this->manager)->call('edit', $this->foreign->id)->assertNotFound();
    });

    test('reception sees every incident but cannot manage them', function () {
        incidentsAs(userWithRole(RoleName::Reception))->call('edit', $this->own->id)->assertForbidden();
    });

    test('the id being edited is locked', function () {
        incidentsAs($this->manager)
            ->call('edit', $this->own->id)
            ->set('editingId', $this->foreign->id);
    })->throws(CannotUpdateLockedPropertyException::class);

    test('a manager who loses the space between opening and saving gets a 404', function () {
        $component = incidentsAs($this->manager)->call('edit', $this->own->id);

        $this->space->update(['manager_id' => $this->admin->id]);

        $component->set('title', 'Cambiado después')->call('save')->assertNotFound();

        expect($this->own->fresh()->title)->toBe('Proyector roto');
    });
});

describe('delete', function () {
    test('the administrator deletes any incident', function () {
        $this->own->update(['status' => IncidentStatus::Closed]);

        incidentsAs($this->admin)
            ->call('delete', $this->own->id)
            ->assertSee(__('Incidencia «:title» borrada.', ['title' => 'Proyector roto']));

        expect(Incident::find($this->own->id))->toBeNull();
    });

    test('the author withdraws their incident while it is open', function () {
        incidentsAs($this->member)
            ->assertSee(__('Retirar'))
            ->call('delete', $this->own->id);

        expect(Incident::find($this->own->id))->toBeNull();
    });

    test('the author cannot withdraw it once someone is working on it', function () {
        $this->own->update(['status' => IncidentStatus::InProgress]);

        incidentsAs($this->member)
            ->assertDontSee(__('Retirar'))
            ->call('delete', $this->own->id)
            ->assertSet('problem', 'Solo puedes retirar una incidencia mientras está abierta. Esta ya está en curso.');

        expect(Incident::find($this->own->id))->not->toBeNull();
    });

    test('the manager of the resource cannot delete an incident of another author', function () {
        incidentsAs($this->manager)->call('delete', $this->own->id)->assertForbidden();

        expect(Incident::find($this->own->id))->not->toBeNull();
    });

    test('a member cannot delete an incident of another user', function () {
        incidentsAs($this->member)->call('delete', $this->foreign->id)->assertNotFound();

        expect(Incident::find($this->foreign->id))->not->toBeNull();
    });

    test('the delete button asks for confirmation', function () {
        incidentsAs($this->admin)->assertSeeHtml('wire:confirm=');
    });
});

test('a guest goes to the login', function () {
    $this->get(route('incidents.index'))->assertRedirect(route('login'));
});

test('the form shows a loading state while saving', function () {
    incidentsAs($this->member)
        ->call('create')
        ->assertSeeHtml('wire:loading.attr="disabled"')
        ->assertSee(__('Guardando…'));
});
