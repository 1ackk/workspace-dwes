<?php

/**
 * A6: cambio de idioma sin recargar. Aquí se prueba el servidor; lo que hace resources/js/locale.js se
 * comprueba a mano con el guion de docs/idiomas.md.
 */

use App\Enums\RoleName;
use App\Livewire\BookingCalendar;
use App\Livewire\ManageBookings;
use App\Livewire\ManageIncidents;
use App\Livewire\ManageResources;
use App\Livewire\ManageSpaces;
use App\Livewire\ManageUsers;
use App\Livewire\MyBookings;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
    $this->admin = userWithRole(RoleName::Admin);
});

test('the language is saved without a redirect when it is asked for as JSON', function () {
    $this->actingAs($this->admin)->postJson(route('locale.update'), ['locale' => 'en'])->assertNoContent();

    expect($this->admin->fresh()->locale)->toBe('en');
});

test('a guest saves it too, and an unknown language is a 422', function () {
    $this->postJson(route('locale.update'), ['locale' => 'en'])->assertNoContent()->assertSessionHas('locale', 'en');
    $this->postJson(route('locale.update'), ['locale' => 'fr'])->assertUnprocessable()->assertSessionHas('locale', 'en');
});

test('every Livewire screen changes its language live and keeps it', function (string $component, string $spanish, string $english) {
    $screen = Livewire::actingAs($this->admin)->test($component)->assertSee($spanish);

    $this->admin->update(['locale' => 'en']);

    $screen->dispatch('locale-changed')->assertSee($english)->assertDontSee($spanish);

    // La petición siguiente repone el idioma que el componente recuerda: tiene que ser el nuevo.
    $screen->call('$refresh')->assertSee($english)->assertDontSee($spanish);
})->with([
    [BookingCalendar::class, 'Franjas del día', 'Slots'],
    [ManageBookings::class, 'Gestión de reservas', 'Booking management'],
    [ManageIncidents::class, 'Nueva incidencia', 'New incident'],
    [ManageResources::class, 'Nuevo recurso', 'New resource'],
    [ManageSpaces::class, 'Nuevo espacio', 'New space'],
    [ManageUsers::class, 'Nuevo usuario', 'New user'],
    [MyBookings::class, 'Mis reservas', 'My bookings'],
]);

test('what is written in a form stays, and its errors change language', function () {
    $screen = Livewire::actingAs($this->admin)->test(ManageIncidents::class)
        ->call('create')
        ->set('title', 'Enchufe sin corriente')
        ->set('description', '<p>Roto</p>')
        ->assertSee('La descripción debe tener al menos 10 caracteres.');

    $this->admin->update(['locale' => 'en']);

    $screen->dispatch('locale-changed')
        ->assertSet('showForm', true)
        ->assertSet('title', 'Enchufe sin corriente')
        ->assertSet('description', '<p>Roto</p>')
        ->assertSee('The description must be at least 10 characters.')
        ->assertDontSee('La descripción debe tener')
        ->assertHasNoErrors(['title', 'resourceId']);
});

test('a notice in the previous language disappears', function () {
    $screen = Livewire::actingAs($this->admin)->test(ManageIncidents::class)->set('notice', 'Incidencia actualizada.');
    $this->admin->update(['locale' => 'en']);

    $screen->dispatch('locale-changed')->assertDontSee('Incidencia actualizada.');
});

test('every page loads Livewire and marks the language form for locale.js', function (string $route) {
    $this->get(route($route))->assertSee('data-locale-form', false)->assertSee('/livewire', false);
})->with(['home', 'login', 'register']);
