<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function validRegistration(array $overrides = []): array
{
    return [
        'name' => 'Ana López',
        'email' => 'ana@workspace.test',
        'password' => 'secreto-de-prueba',
        'password_confirmation' => 'secreto-de-prueba',
        ...$overrides,
    ];
}

test('shows the registration form', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('name="password_confirmation"', false);
});

test('registers a user and logs them in', function () {
    $this->post(route('register'), validRegistration())
        ->assertRedirect(route('dashboard'));

    $user = User::where('email', 'ana@workspace.test')->firstOrFail();

    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Ana López')
        ->and(Hash::check('secreto-de-prueba', $user->password))->toBeTrue();
});

test('gives the default role to a registered user', function () {
    $this->post(route('register'), validRegistration());

    $user = User::where('email', 'ana@workspace.test')->firstOrFail();

    expect($user->getRoleNames()->all())->toBe([RoleName::Member->value]);
});

test('regenerates the session when registering', function () {
    $sessionId = session()->getId();

    $this->post(route('register'), validRegistration());

    expect(session()->getId())->not->toBe($sessionId);
});

test('stores the email in lowercase', function () {
    $this->post(route('register'), validRegistration(['email' => '  ANA@workspace.test ']));

    expect(User::where('email', 'ana@workspace.test')->exists())->toBeTrue();
});

test('rejects an email that is already registered and shows the error', function () {
    User::factory()->create(['email' => 'ana@workspace.test']);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register'), validRegistration())
        ->assertOk()
        ->assertSee(__('Ya existe una cuenta con este correo electrónico.'))
        ->assertSee('value="Ana López"', false);

    $this->assertGuest();
    expect(User::count())->toBe(1);
});

test('rejects a registered email written in another case', function () {
    User::factory()->create(['email' => 'ana@workspace.test']);

    $this->post(route('register'), validRegistration(['email' => 'ANA@workspace.test']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(1);
});

test('rejects the email of a soft deleted user with a validation error', function () {
    User::factory()->create(['email' => 'ana@workspace.test'])->delete();

    $this->post(route('register'), validRegistration())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'email' => __('Ya existe una cuenta con este correo electrónico.'),
        ]);

    $this->assertGuest();
    expect(User::withTrashed()->where('email', 'ana@workspace.test')->count())->toBe(1);
});

test('rejects a password without confirmation and shows the error', function () {
    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register'), validRegistration(['password_confirmation' => 'otra-distinta']))
        ->assertOk()
        ->assertSee(__('La confirmación de la contraseña no coincide.'));

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('rejects a short password', function () {
    $this->post(route('register'), validRegistration(['password' => 'corta', 'password_confirmation' => 'corta']))
        ->assertSessionHasErrors([
            'password' => __('La contraseña debe tener al menos :min caracteres.', ['min' => 8]),
        ]);
});

test('rejects missing data', function () {
    $this->post(route('register'), [])
        ->assertSessionHasErrors(['name', 'email', 'password']);

    expect(User::count())->toBe(0);
});

test('rejects each invalid field with its message in Spanish', function (array $data, string $field, string $message) {
    User::factory()->create(['email' => 'luis@workspace.test']);

    $this->post(route('register'), validRegistration($data))
        ->assertSessionHasErrors([$field => $message]);

    expect(User::query()->where('email', 'ana@workspace.test')->exists())->toBeFalse();
})->with([
    'sin nombre' => [['name' => ''], 'name', 'El nombre es obligatorio.'],
    'nombre que no es texto' => [['name' => ['Ana']], 'name', 'El nombre no es válido.'],
    'nombre largo' => [['name' => str_repeat('a', 256)], 'name', 'El nombre no puede superar los 255 caracteres.'],
    'sin correo' => [['email' => ''], 'email', 'El correo electrónico es obligatorio.'],
    'correo mal formado' => [['email' => 'ana-arroba-workspace'], 'email', 'El correo electrónico no es válido.'],
    'correo largo' => [['email' => str_repeat('a', 250).'@workspace.test'], 'email', 'El correo electrónico no puede superar los 255 caracteres.'],
    'correo repetido' => [['email' => 'luis@workspace.test'], 'email', 'Ya existe una cuenta con este correo electrónico.'],
    'sin contraseña' => [['password' => '', 'password_confirmation' => ''], 'password', 'La contraseña es obligatoria.'],
    'contraseña corta' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password', 'La contraseña debe tener al menos 8 caracteres.'],
    'confirmación distinta' => [['password_confirmation' => 'otra-distinta'], 'password', 'La confirmación de la contraseña no coincide.'],
]);

test('rejects an email sent as an array', function () {
    $this->post(route('register'), validRegistration(['email' => ['ana@workspace.test']]))
        ->assertSessionHasErrors('email');
});
