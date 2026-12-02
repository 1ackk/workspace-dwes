<?php

use App\Enums\RoleName;
use App\Livewire\ManageSpaces;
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
    $this->space = Space::factory()->create([
        'manager_id' => $this->manager->id,
        'name' => 'Espacio Propio',
        'cancellation_notice_hours' => 24,
    ]);
    $this->otherSpace = Space::factory()->create([
        'manager_id' => userWithRole(RoleName::SpaceManager)->id,
        'name' => 'Espacio Ajeno',
        'cancellation_notice_hours' => 24,
    ]);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

/**
 * El formulario de alta relleno con datos válidos, como el administrador.
 */
function newSpaceForm($test, array $overrides = [])
{
    $component = Livewire::actingAs($test->admin)->test(ManageSpaces::class)->call('create');

    return $component->set([
        'name' => 'Espacio Nuevo',
        'description' => 'Planta con luz natural.',
        'location' => 'Calle Nueva 2',
        'noticeHours' => '48',
        'opensAt' => '09:00',
        'closesAt' => '18:30',
        'managerId' => (string) $test->manager->id,
        ...$overrides,
    ]);
}

describe('list', function () {
    test('a manager lists only their spaces', function () {
        Livewire::actingAs($this->manager)
            ->test(ManageSpaces::class)
            ->assertSee('Espacio Propio')
            ->assertDontSee('Espacio Ajeno');
    });

    test('an administrator lists every space with its schedule, manager and resources', function () {
        Resource::factory()->count(2)->for($this->space)->create();

        Livewire::actingAs($this->admin)
            ->test(ManageSpaces::class)
            ->assertSee('Espacio Propio')
            ->assertSee('Espacio Ajeno')
            ->assertSee('08:00–20:00')
            ->assertSee($this->manager->name)
            ->assertViewHas('managers');

        expect(Livewire::actingAs($this->admin)->test(ManageSpaces::class)->get('spaces')->firstWhere('id', $this->space->id)->resources_count)->toBe(2);
    });

    test('the page opens through its route and loads the relations eagerly', function () {
        Model::preventLazyLoading();

        $this->actingAs($this->admin)
            ->get(route('manager.spaces.index'))
            ->assertOk()
            ->assertSeeLivewire(ManageSpaces::class);
    });

    test('the manager and admin pages link to the spaces', function (RoleName $role, string $page) {
        $this->actingAs(userWithRole($role))
            ->get(route($page))
            ->assertOk()
            ->assertSee(route('manager.spaces.index'));
    })->with([
        'responsable' => [RoleName::SpaceManager, 'manager.index'],
        'administrador' => [RoleName::Admin, 'admin.index'],
    ]);

    test('only the administrator sees the buttons to create and delete', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->assertSee(__('Nuevo espacio'))
            ->assertSeeHtml('wire:click="delete('.$this->space->id.')"');

        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->assertDontSee(__('Nuevo espacio'))
            ->assertDontSeeHtml('wire:click="delete(')
            ->assertSeeHtml('wire:click="edit('.$this->space->id.')"');
    });
});

describe('create', function () {
    test('the administrator creates a space with its schedule and manager', function () {
        newSpaceForm($this)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee(__('Espacio creado.'))
            ->assertSee('Espacio Nuevo');

        $space = Space::where('name', 'Espacio Nuevo')->firstOrFail();

        expect($space->manager_id)->toBe($this->manager->id)
            ->and($space->description)->toBe('Planta con luz natural.')
            ->and($space->location)->toBe('Calle Nueva 2')
            ->and($space->cancellation_notice_hours)->toBe(48)
            ->and(substr($space->opens_at, 0, 5))->toBe('09:00')
            ->and(substr($space->closes_at, 0, 5))->toBe('18:30');
    });

    test('a manager cannot open the form or create a space', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('create')
            ->assertForbidden();

        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->set('name', 'Colado')
            ->set('location', 'Calle 1')
            ->set('managerId', (string) $this->manager->id)
            ->call('save')
            ->assertForbidden();

        expect(Space::where('name', 'Colado')->exists())->toBeFalse();
    });

    test('rejects invalid data with messages in Spanish and creates nothing', function (array $data, string $field, string $message) {
        $component = newSpaceForm($this, $data)
            ->call('save')
            ->assertHasErrors($field)
            ->assertSet('showForm', true);

        // Se compara el texto aparte: assertHasErrors() toma lo que va tras ":" por parámetros de una
        // regla y algunos mensajes llevan horas ("08:00").
        expect($component->errors()->first($field))->toBe($message);

        expect(Space::count())->toBe(2);
    })->with([
        'sin nombre' => [['name' => ''], 'name', 'El nombre es obligatorio.'],
        'nombre repetido' => [['name' => 'Espacio Ajeno'], 'name', 'Ya existe un espacio con ese nombre.'],
        // Auditoría (parte 7): se valida el texto ya recortado, como se guarda.
        'nombre repetido con espacios alrededor' => [['name' => '  Espacio Ajeno  '], 'name', 'Ya existe un espacio con ese nombre.'],
        'nombre solo con espacios' => [['name' => '   '], 'name', 'El nombre es obligatorio.'],
        'ubicación solo con espacios' => [['location' => '   '], 'location', 'La ubicación es obligatoria.'],
        'nombre largo' => [['name' => str_repeat('a', 256)], 'name', 'El nombre no puede superar los 255 caracteres.'],
        'descripción larga' => [['description' => str_repeat('a', 2001)], 'description', 'La descripción no puede superar los 2000 caracteres.'],
        'sin ubicación' => [['location' => ''], 'location', 'La ubicación es obligatoria.'],
        'antelación vacía' => [['noticeHours' => ''], 'noticeHours', 'La antelación de cancelación es obligatoria.'],
        'antelación negativa' => [['noticeHours' => '-1'], 'noticeHours', 'La antelación de cancelación no puede ser negativa.'],
        'antelación no entera' => [['noticeHours' => '2.5'], 'noticeHours', 'La antelación de cancelación debe ser un número entero de horas.'],
        'apertura que no es en punto ni y media' => [['opensAt' => '09:15'], 'opensAt', 'La hora de apertura debe ser en punto o y media (por ejemplo, 08:00 o 08:30).'],
        'cierre mal formado' => [['closesAt' => '25:00'], 'closesAt', 'La hora de cierre debe ser en punto o y media (por ejemplo, 20:00 o 20:30).'],
        'cierre antes de abrir' => [['closesAt' => '08:00'], 'closesAt', 'La hora de cierre tiene que ser posterior a la de apertura.'],
        'cierre igual a la apertura' => [['closesAt' => '09:00'], 'closesAt', 'La hora de cierre tiene que ser posterior a la de apertura.'],
        'sin responsable' => [['managerId' => ''], 'managerId', 'Elige el responsable del espacio.'],
    ]);

    test('the manager must have the space manager role', function () {
        newSpaceForm($this, ['managerId' => (string) userWithRole(RoleName::Member)->id])
            ->call('save')
            ->assertHasErrors(['managerId' => 'El responsable tiene que ser un usuario con el rol de responsable de espacio.']);
    });

    test('an invalid opening time does not give a misleading closing error', function () {
        newSpaceForm($this, ['opensAt' => 'mañana'])
            ->call('save')
            ->assertHasErrors('opensAt')
            ->assertHasNoErrors('closesAt');
    });

    test('validates each field when leaving it, before saving', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('create')
            ->set('name', 'Espacio Ajeno')
            ->assertHasErrors(['name' => 'Ya existe un espacio con ese nombre.'])
            ->set('name', 'Otro nombre')
            ->assertHasNoErrors('name');
    });
});

describe('edit', function () {
    test('a manager edits their space', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('edit', $this->space->id)
            ->assertSet('editingId', $this->space->id)
            ->assertSet('name', 'Espacio Propio')
            ->set('name', 'Espacio Renovado')
            ->set('description', '')
            ->set('noticeHours', '48')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(__('Espacio actualizado.'));

        $this->space->refresh();

        expect($this->space->name)->toBe('Espacio Renovado')
            ->and($this->space->description)->toBeNull()
            ->and($this->space->cancellation_notice_hours)->toBe(48);
    });

    test('an administrator edits any space', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('edit', $this->otherSpace->id)
            ->set('name', 'Renombrado')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->otherSpace->fresh()->name)->toBe('Renombrado');
    });

    test('keeps its own name without a uniqueness error', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('edit', $this->space->id)
            ->call('save')
            ->assertHasNoErrors();
    });

    test('editing never changes the manager or the opening hours', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('edit', $this->space->id)
            ->set('managerId', (string) $this->otherSpace->manager_id)
            ->set('opensAt', '06:00')
            ->call('save')
            ->assertHasNoErrors();

        $this->space->refresh();

        expect($this->space->manager_id)->toBe($this->manager->id)
            ->and($this->space->opens_at)->toBe('08:00:00');
    });

    test('a manager cannot open or save another space', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('edit', $this->otherSpace->id)
            ->assertNotFound();

        expect($this->otherSpace->fresh()->name)->toBe('Espacio Ajeno');
    });

    test('the id being edited is locked: the browser cannot point it to another space', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('edit', $this->space->id)
            ->set('editingId', $this->otherSpace->id);
    })->throws(CannotUpdateLockedPropertyException::class);

    test('a manager who loses the space between opening and saving gets a 404', function () {
        $component = Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('edit', $this->space->id);

        $this->space->update(['manager_id' => $this->otherSpace->manager_id]);

        $component->set('name', 'Robado')->call('save')->assertNotFound();

        expect($this->space->fresh()->name)->toBe('Espacio Propio');
    });
});

describe('delete', function () {
    test('the administrator deletes a space without resources', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('delete', $this->space->id)
            ->assertSee(__('Espacio «:name» borrado.', ['name' => 'Espacio Propio']))
            ->assertDontSee('Espacio Propio</td>', false);

        expect(Space::find($this->space->id))->toBeNull();
    });

    test('a space with resources is not deleted and the reason is shown', function () {
        Resource::factory()->count(2)->for($this->space)->create();

        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('delete', $this->space->id)
            ->assertSet('problem', 'No se puede borrar «Espacio Propio»: tiene 2 recursos. Bórralos o muévelos antes.');

        expect(Space::find($this->space->id))->not->toBeNull();
    });

    test('a manager cannot delete even their own space', function () {
        Livewire::actingAs($this->manager)->test(ManageSpaces::class)
            ->call('delete', $this->space->id)
            ->assertForbidden();

        expect(Space::find($this->space->id))->not->toBeNull();
    });

    test('the delete button asks for confirmation', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->assertSeeHtml('wire:confirm=');
    });
});

describe('access', function () {
    test('other roles receive a 403', function (RoleName $role) {
        $this->actingAs(userWithRole($role))
            ->get(route('manager.spaces.index'))
            ->assertForbidden();
    })->with([
        'usuario' => RoleName::Member,
        'recepción' => RoleName::Reception,
        'contable' => RoleName::Accountant,
    ]);

    test('a guest goes to the login', function () {
        $this->get(route('manager.spaces.index'))->assertRedirect(route('login'));
    });

    test('the form shows a loading state while saving', function () {
        Livewire::actingAs($this->admin)->test(ManageSpaces::class)
            ->call('create')
            ->assertSeeHtml('wire:loading.attr="disabled"')
            ->assertSee(__('Guardando…'));
    });
});
