<?php

use App\Enums\ResourceType;
use App\Enums\RoleName;
use App\Livewire\ManageResources;
use App\Models\Booking;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\Space;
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
    $this->space = Space::factory()->create(['manager_id' => $this->manager->id, 'name' => 'Espacio Propio']);
    $this->otherSpace = Space::factory()->create(['name' => 'Espacio Ajeno']);
    $this->resource = Resource::factory()->for($this->space)->create(['name' => 'Puesto Propio']);
    $this->otherResource = Resource::factory()->for($this->otherSpace)->create(['name' => 'Puesto Ajeno']);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

/**
 * El formulario de alta relleno con datos válidos, como el responsable del espacio.
 */
function newResourceForm($test, array $overrides = [])
{
    return Livewire::actingAs($test->manager)->test(ManageResources::class)->call('create')->set([
        'spaceId' => (string) $test->space->id,
        'name' => 'Sala Nueva',
        'type' => ResourceType::Room->value,
        'description' => 'Con pizarra.',
        'capacity' => '6',
        'hourlyRate' => '12.50',
        ...$overrides,
    ]);
}

describe('list', function () {
    test('a manager lists only the resources of their spaces', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->assertSee('Puesto Propio')
            ->assertDontSee('Puesto Ajeno')
            ->assertDontSee('Espacio Ajeno');
    });

    test('an administrator lists every resource', function () {
        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->assertSee('Puesto Propio')
            ->assertSee('Puesto Ajeno');
    });

    test('the page opens through its route and loads the relations eagerly', function () {
        Model::preventLazyLoading();

        $this->actingAs($this->admin)
            ->get(route('manager.resources.index'))
            ->assertOk()
            ->assertSeeLivewire(ManageResources::class);
    });

    test('filters by name and by space, and keeps the filters in the URL', function () {
        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->set('search', 'propio')
            ->assertSee('Puesto Propio')
            ->assertDontSee('Puesto Ajeno')
            ->set('search', '')
            ->set('spaceFilter', (string) $this->otherSpace->id)
            ->assertSee('Puesto Ajeno')
            ->assertDontSee('Puesto Propio');

        Livewire::actingAs($this->admin)->withQueryParams(['search' => 'Ajeno'])->test(ManageResources::class)
            ->assertSee('Puesto Ajeno')
            ->assertDontSee('Puesto Propio');
    });

    test('filtering by a foreign space shows nothing to a manager', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->set('spaceFilter', (string) $this->otherSpace->id)
            ->assertDontSee('Puesto Ajeno')
            ->assertSee('No hay recursos que mostrar.');
    });

    test('a filter goes back to the first page', function () {
        Resource::factory()->count(ManageResources::PER_PAGE)->for($this->space)->create();

        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('gotoPage', 2)
            ->assertSet('paginators.page', 2)
            ->set('search', 'Puesto')
            ->assertSet('paginators.page', 1);
    });

    test('only the administrator sees the button to delete', function () {
        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->assertSeeHtml('wire:click="delete('.$this->resource->id.')"')
            ->assertSeeHtml('wire:confirm=');

        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->assertDontSeeHtml('wire:click="delete(')
            ->assertSeeHtml('wire:click="edit('.$this->resource->id.')"');
    });

    test('the manager and admin pages link to the list', function (RoleName $role, string $page) {
        $this->actingAs(userWithRole($role))->get(route($page))->assertOk()->assertSee(route('manager.resources.index'));
    })->with([
        'responsable' => [RoleName::SpaceManager, 'manager.index'],
        'administrador' => [RoleName::Admin, 'admin.index'],
    ]);
});

describe('create', function () {
    test('the form offers only the spaces the user manages', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)->call('create')
            ->assertViewHas('spaces', [$this->space->id => 'Espacio Propio']);

        expect(Livewire::actingAs($this->admin)->test(ManageResources::class)->call('create')->viewData('spaces'))->toHaveCount(2);
    });

    test('a manager creates a resource in their space', function () {
        newResourceForm($this)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('Recurso creado.')
            ->assertSee('Sala Nueva');

        $resource = Resource::where('name', 'Sala Nueva')->firstOrFail();

        expect($resource->space_id)->toBe($this->space->id)
            ->and($resource->type)->toBe(ResourceType::Room)
            ->and($resource->description)->toBe('<p>Con pizarra.</p>')
            ->and($resource->capacity)->toBe(6)
            ->and($resource->hourly_rate)->toBe('12.50')
            ->and($resource->active)->toBeTrue();
    });

    test('a manager cannot create in another space', function () {
        newResourceForm($this, ['spaceId' => (string) $this->otherSpace->id])
            ->call('save')
            ->assertHasErrors(['spaceId' => 'El espacio no existe o no lo gestionas.']);

        expect(Resource::where('name', 'Sala Nueva')->exists())->toBeFalse();
    });

    test('an administrator creates in any space', function () {
        Livewire::actingAs($this->admin)->test(ManageResources::class)->call('create')
            ->set(['spaceId' => (string) $this->otherSpace->id, 'name' => 'Sala Nueva', 'type' => 'room', 'capacity' => '4', 'hourlyRate' => '10'])
            ->call('save')
            ->assertHasNoErrors();

        expect(Resource::where('name', 'Sala Nueva')->value('space_id'))->toBe($this->otherSpace->id);
    });

    test('rejects each invalid field with its message in Spanish', function (string $field, string $value, string $message) {
        $component = newResourceForm($this, [$field => $value])->call('save')->assertHasErrors($field)->assertSet('showForm', true);

        expect($component->errors()->first($field))->toBe($message)
            ->and(Resource::count())->toBe(2);
    })->with([
        'sin espacio' => ['spaceId', '', 'El espacio es obligatorio.'],
        'espacio inexistente' => ['spaceId', '999999', 'El espacio no existe o no lo gestionas.'],
        'sin nombre' => ['name', '', 'El nombre es obligatorio.'],
        'nombre solo con espacios' => ['name', '   ', 'El nombre es obligatorio.'],
        'nombre largo' => ['name', str_repeat('a', 256), 'El nombre no puede superar los 255 caracteres.'],
        'nombre repetido en el espacio' => ['name', 'Puesto Propio', 'Ya existe un recurso con este nombre en el espacio.'],
        'nombre repetido con otras mayúsculas y espacios' => ['name', '  PUESTO propio ', 'Ya existe un recurso con este nombre en el espacio.'],
        'sin tipo' => ['type', '', 'El tipo es obligatorio.'],
        'tipo fuera del enum' => ['type', 'garage', 'El tipo no es válido.'],
        'descripción larga' => ['description', str_repeat('a', 2001), 'La descripción no puede superar los 2000 caracteres.'],
        'sin capacidad' => ['capacity', '', 'La capacidad es obligatoria.'],
        'capacidad decimal' => ['capacity', '1.5', 'La capacidad debe ser un número entero.'],
        'capacidad negativa' => ['capacity', '-1', 'La capacidad no puede ser negativa.'],
        'capacidad excesiva' => ['capacity', '65536', 'La capacidad no puede superar 65535.'],
        'sin tarifa' => ['hourlyRate', '', 'La tarifa por hora es obligatoria.'],
        'tarifa no numérica' => ['hourlyRate', 'gratis', 'La tarifa por hora debe ser un número.'],
        'tarifa negativa' => ['hourlyRate', '-0.01', 'La tarifa por hora no puede ser negativa.'],
        'tarifa con tres decimales' => ['hourlyRate', '1.234', 'La tarifa por hora admite como máximo dos decimales.'],
        'tarifa excesiva' => ['hourlyRate', '1000000', 'La tarifa por hora no puede superar 999999.99.'],
    ]);

    test('allows a name already used in another space', function () {
        newResourceForm($this, ['name' => 'Puesto Ajeno'])->call('save')->assertHasNoErrors();

        expect(Resource::where('name', 'Puesto Ajeno')->count())->toBe(2);
    });

    test('validates each field when leaving it, before saving', function () {
        newResourceForm($this)
            ->set('capacity', '-1')
            ->assertHasErrors(['capacity' => 'La capacidad no puede ser negativa.'])
            ->set('capacity', '3')
            ->assertHasNoErrors('capacity');
    });
});

describe('edit', function () {
    test('a manager edits a resource of their space and deactivates it', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->assertSet('name', 'Puesto Propio')
            ->assertSet('active', true)
            ->set('name', 'Puesto Renovado')
            ->set('description', '')
            ->set('active', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Recurso actualizado.')
            ->assertSee('Inactivo');

        $this->resource->refresh();

        expect($this->resource->name)->toBe('Puesto Renovado')
            ->and($this->resource->description)->toBeNull()
            ->and($this->resource->active)->toBeFalse();
    });

    test('can keep the same name', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->call('save')
            ->assertHasNoErrors();
    });

    test('a manager cannot open a resource of another space', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->otherResource->id)
            ->assertNotFound();
    });

    test('a manager cannot move their resource to another space', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->set('spaceId', (string) $this->otherSpace->id)
            ->call('save')
            ->assertHasErrors('spaceId');

        expect($this->resource->fresh()->space_id)->toBe($this->space->id);
    });

    test('a manager who loses the space between opening and saving gets a 404', function () {
        $component = Livewire::actingAs($this->manager)->test(ManageResources::class)->call('edit', $this->resource->id);
        $this->space->update(['manager_id' => $this->otherSpace->manager_id]);

        $component->set('name', 'Robado')->call('save')->assertNotFound();

        expect($this->resource->fresh()->name)->toBe('Puesto Propio');
    });

    test('changing the rate does not change the price of the bookings that already exist', function () {
        $start = now()->addDay()->setTime(10, 0);
        $booking = Booking::factory()->confirmed()->withSlot($this->resource, $start, $start->addHours(2))->create();
        $before = $booking->refresh()->total;

        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->set('hourlyRate', '99')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->resource->fresh()->hourly_rate)->toBe('99.00')
            ->and($booking->fresh()->total)->toBe($before);
    });

    test('the id being edited is locked', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->set('editingId', $this->otherResource->id);
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('delete', function () {
    test('the administrator deletes a resource that was never used', function () {
        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->call('edit', $this->resource->id)
            ->call('delete', $this->resource->id)
            ->assertSee('Recurso «Puesto Propio» borrado.')
            ->assertSet('showForm', false);

        expect(Resource::find($this->resource->id))->toBeNull();
    });

    test('a resource with bookings or incidents is not deleted and the reason is shown', function (Closure $use) {
        $use($this->resource);

        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->call('delete', $this->resource->id)
            ->assertSet('problem', 'No se puede borrar «Puesto Propio» porque tiene reservas o incidencias. Desactívalo para que no se pueda reservar.');

        expect(Resource::find($this->resource->id))->not->toBeNull();
    })->with([
        'reserva' => [fn (Resource $resource) => Booking::factory()->cancelled()->withSlot($resource, now(), now()->addHour())->create()],
        'incidencia' => [fn (Resource $resource) => Incident::factory()->for($resource)->create()],
    ]);

    test('a manager cannot delete even their own resource', function () {
        Livewire::actingAs($this->manager)->test(ManageResources::class)
            ->call('delete', $this->resource->id)
            ->assertForbidden();

        expect(Resource::find($this->resource->id))->not->toBeNull();
    });
});

describe('access', function () {
    test('other roles receive a 403', function (RoleName $role) {
        $this->actingAs(userWithRole($role))->get(route('manager.resources.index'))->assertForbidden();
    })->with([
        'usuario' => RoleName::Member,
        'recepción' => RoleName::Reception,
        'contable' => RoleName::Accountant,
    ]);

    test('a role without permissions cannot call the actions of the component', function (string $action) {
        Livewire::actingAs(userWithRole(RoleName::Member))->test(ManageResources::class)->call($action)->assertForbidden();
    })->with(['create', 'save']);

    test('a guest goes to the login', function () {
        $this->get(route('manager.resources.index'))->assertRedirect(route('login'));
    });
});
