<?php

use App\Enums\RoleName;
use App\Livewire\ManageUsers;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->admin = userWithRole(RoleName::Admin);
    $this->admin->update(['name' => 'Alicia Admin', 'email' => 'alicia@workspace.test']);
    $this->member = userWithRole(RoleName::Member);
    $this->member->update(['name' => 'Marta Miembro', 'email' => 'marta@workspace.test']);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

function newUserForm($test, array $overrides = [])
{
    return Livewire::actingAs($test->admin)->test(ManageUsers::class)->call('create')->set([
        'name' => 'Nuria Nueva',
        'email' => 'nuria@workspace.test',
        'role' => RoleName::Reception->value,
        'locale' => 'en',
        'password' => 'secreto-de-prueba',
        'passwordConfirmation' => 'secreto-de-prueba',
        ...$overrides,
    ]);
}

describe('list', function () {
    test('lists the users with their role and loads the relations eagerly', function () {
        Model::preventLazyLoading();

        $this->actingAs($this->admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSeeLivewire(ManageUsers::class)
            ->assertSee('Marta Miembro')
            ->assertSee('marta@workspace.test')
            ->assertSee('Administrador');
    });

    test('filters by name, email and role', function () {
        $list = fn (array $filters) => Livewire::actingAs($this->admin)->test(ManageUsers::class)->set($filters)->get('users')->pluck('name')->all();

        expect($list(['search' => 'marta']))->toBe(['Marta Miembro'])
            ->and($list(['search' => 'alicia@']))->toBe(['Alicia Admin'])
            ->and($list(['roleFilter' => RoleName::Member->value]))->toBe(['Marta Miembro'])
            ->and($list(['roleFilter' => RoleName::Member->value, 'search' => 'alicia']))->toBe([])
            ->and($list(['roleFilter' => 'inventado']))->toHaveCount(2);
    });

    test('the deleted users only appear with their filter', function () {
        $this->member->delete();

        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->assertDontSee('Marta Miembro')
            ->set('trashed', true)
            ->assertSee('Marta Miembro')
            ->assertSee('Recuperar')
            ->assertDontSee('alicia@workspace.test');
    });

    test('a filter goes back to the first page', function () {
        User::factory()->count(ManageUsers::PER_PAGE)->create();

        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('gotoPage', 2)
            ->set('search', 'Marta')
            ->assertSet('paginators.page', 1)
            ->assertSee('Marta Miembro');
    });
});

describe('create', function () {
    test('the administrator creates a user with a role, and the user can log in', function () {
        newUserForm($this, ['email' => '  NURIA@workspace.test '])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('password', '')
            ->assertSee('Usuario creado.');

        $user = User::where('email', 'nuria@workspace.test')->firstOrFail();

        expect($user->hasExactRoles(RoleName::Reception))->toBeTrue()
            ->and($user->locale)->toBe('en')
            ->and(Hash::check('secreto-de-prueba', $user->password))->toBeTrue();
    });

    test('rejects each invalid field with its message in Spanish', function (array $data, string $field, string $message) {
        $component = newUserForm($this, $data)->call('save')->assertHasErrors($field)->assertSet('showForm', true);

        expect($component->errors()->first($field))->toBe($message)
            ->and(User::count())->toBe(2);
    })->with([
        'sin nombre' => [['name' => '   '], 'name', 'El nombre es obligatorio.'],
        'nombre largo' => [['name' => str_repeat('a', 256)], 'name', 'El nombre no puede superar los 255 caracteres.'],
        'sin correo' => [['email' => ''], 'email', 'El correo electrónico es obligatorio.'],
        'correo mal formado' => [['email' => 'nuria'], 'email', 'El correo electrónico no es válido.'],
        'correo largo' => [['email' => str_repeat('a', 250).'@workspace.test'], 'email', 'El correo electrónico no puede superar los 255 caracteres.'],
        'correo repetido con mayúsculas' => [['email' => 'MARTA@workspace.test'], 'email', 'Ya existe una cuenta con este correo electrónico.'],
        'sin rol' => [['role' => ''], 'role', 'Elige un rol.'],
        'rol inventado' => [['role' => 'jefe'], 'role', 'El rol no es válido.'],
        'sin idioma' => [['locale' => ''], 'locale', 'Elige un idioma.'],
        'idioma no disponible' => [['locale' => 'fr'], 'locale', 'El idioma no es válido.'],
        'sin contraseña' => [['password' => '', 'passwordConfirmation' => ''], 'password', 'La contraseña es obligatoria.'],
        'contraseña corta' => [['password' => 'corta', 'passwordConfirmation' => 'corta'], 'password', 'La contraseña debe tener al menos 8 caracteres.'],
        'confirmación distinta' => [['passwordConfirmation' => 'otra-cosa'], 'password', 'La confirmación de la contraseña no coincide.'],
    ]);

    test('the email of a deleted user is still taken', function () {
        $this->member->delete();

        newUserForm($this, ['email' => 'marta@workspace.test'])
            ->call('save')
            ->assertHasErrors(['email' => 'Ya existe una cuenta con este correo electrónico.']);
    });
});

describe('edit', function () {
    test('the administrator changes the data and the role without touching the password', function () {
        $password = $this->member->password;

        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('edit', $this->member->id)
            ->assertSet('email', 'marta@workspace.test')
            ->assertSet('role', RoleName::Member->value)
            ->assertSet('password', '')
            ->set('name', 'Marta Recepción')
            ->set('role', RoleName::Reception->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Usuario actualizado.');

        $user = User::findOrFail($this->member->id);

        expect($user->name)->toBe('Marta Recepción')
            ->and($user->hasExactRoles(RoleName::Reception))->toBeTrue()
            ->and($user->password)->toBe($password);
    });

    test('a new password replaces the old one', function () {
        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('edit', $this->member->id)
            ->set('password', 'otra-contraseña')
            ->set('passwordConfirmation', 'otra-contraseña')
            ->call('save')
            ->assertHasNoErrors();

        expect(Hash::check('otra-contraseña', $this->member->fresh()->password))->toBeTrue();
    });

    test('nobody changes their own role, but can edit the rest of their data', function () {
        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('edit', $this->admin->id)
            ->set('role', RoleName::Member->value)
            ->call('save')
            ->assertHasErrors(['role' => 'No puedes cambiar tu propio rol.'])
            ->set('role', RoleName::Admin->value)
            ->set('name', 'Alicia Cambiada')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->admin->fresh()->name)->toBe('Alicia Cambiada')
            ->and($this->admin->fresh()->hasRole(RoleName::Admin))->toBeTrue();
    });

    test('a manager with spaces keeps the role', function () {
        $manager = userWithRole(RoleName::SpaceManager);
        Space::factory()->create(['manager_id' => $manager->id]);

        $component = Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('edit', $manager->id)
            ->set('role', RoleName::Member->value)
            ->call('save');

        expect($component->errors()->first('role'))->toBe('Es responsable de algún espacio: no se le puede cambiar el rol.')
            ->and($manager->fresh()->hasRole(RoleName::SpaceManager))->toBeTrue();
    });

    test('the id being edited is locked', function () {
        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('edit', $this->member->id)
            ->set('editingId', $this->admin->id);
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('delete and restore', function () {
    test('deleting is logical: the history stays and the user can come back', function () {
        $booking = Booking::factory()->cancelled()->for($this->member, 'user')->create();

        $component = Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('delete', $this->member->id)
            ->assertSee('«Marta Miembro» está dado de baja.');

        expect(User::find($this->member->id))->toBeNull()
            ->and($booking->fresh()->user_id)->toBe($this->member->id);

        $component->set('trashed', true)
            ->call('restore', $this->member->id)
            ->assertSee('«Marta Miembro» vuelve a estar activo.');

        expect(User::findOrFail($this->member->id)->hasRole(RoleName::Member))->toBeTrue();
    });

    test('a deleted user cannot log in', function () {
        $this->member->delete();

        $this->post(route('login.store'), ['email' => 'marta@workspace.test', 'password' => 'password']);

        $this->assertGuest();
    });

    test('is rejected with the reason when it would leave something hanging', function (Closure $prepare, string $message) {
        $user = $prepare($this);

        Livewire::actingAs($this->admin)->test(ManageUsers::class)
            ->call('delete', $user->id)
            ->assertSet('problem', $message);

        expect(User::find($user->id))->not->toBeNull();
    })->with([
        'uno mismo' => [fn ($test) => $test->admin, 'No puedes darte de baja a ti mismo.'],
        'responsable con espacios' => [function () {
            $manager = userWithRole(RoleName::SpaceManager);
            $manager->update(['name' => 'Rosa']);
            Space::factory()->create(['manager_id' => $manager->id]);

            return $manager;
        }, 'No se puede dar de baja a «Rosa»: es responsable de algún espacio.'],
        'miembro con una reserva por delante' => [function ($test) {
            $start = now()->addDay()->setTime(10, 0);
            Booking::factory()->confirmed()->for($test->member, 'user')->withSlot(Resource::factory()->create(), $start, $start->addHour())->create();

            return $test->member;
        }, 'No se puede dar de baja a «Marta Miembro»: tiene 1 reserva por delante. Cancélala antes.'],
    ]);
});

describe('access', function () {
    test('reception consults the list but has no buttons and cannot call the actions', function () {
        $reception = userWithRole(RoleName::Reception);

        $this->actingAs($reception)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Marta Miembro')
            ->assertDontSee('wire:click="edit(', false)
            ->assertDontSee('Nuevo usuario');
    });

    test('every action needs users.manage', function (string $action, bool $withId) {
        $component = Livewire::actingAs(userWithRole(RoleName::Reception))->test(ManageUsers::class);

        ($withId ? $component->call($action, $this->member->id) : $component->call($action))->assertForbidden();

        expect(User::find($this->member->id))->not->toBeNull();
    })->with([['create', false], ['save', false], ['edit', true], ['delete', true], ['restore', true]]);

    test('other roles receive a 403', function (RoleName $role) {
        $this->actingAs(userWithRole($role))->get(route('users.index'))->assertForbidden();
    })->with([
        'usuario' => RoleName::Member,
        'responsable' => RoleName::SpaceManager,
        'contable' => RoleName::Accountant,
    ]);

    test('a guest goes to the login', function () {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    });
});
