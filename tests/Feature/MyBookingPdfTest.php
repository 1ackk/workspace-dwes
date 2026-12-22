<?php

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\Space;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->owner = userWithRole(RoleName::Member);
    $this->owner->update(['name' => 'Marta Miembro', 'email' => 'marta@workspace.test']);

    // El segundo espacio pide más antelación: su límite (8 dic 09:00) manda sobre el primero.
    $ground = Space::factory()->create(['name' => 'Planta Baja', 'location' => 'Calle Mayor 1', 'cancellation_notice_hours' => 24]);
    $upper = Space::factory()->create(['name' => 'Planta Alta', 'cancellation_notice_hours' => 48]);
    $this->booking = Booking::factory()->confirmed()->for($this->owner, 'user')
        ->withSlot(Resource::factory()->for($ground)->create(['name' => 'Sala Azul']), Carbon::parse('2026-12-10 08:00'), Carbon::parse('2026-12-10 10:00'))
        ->withSlot(Resource::factory()->for($upper)->create(['name' => 'Sala Roja']), Carbon::parse('2026-12-10 09:00'), Carbon::parse('2026-12-10 10:00'))
        ->create(['date' => '2026-12-10']);
});

test('the owner downloads a real PDF from the detail', function () {
    $this->actingAs($this->owner)
        ->get(route('my-bookings.show', $this->booking))
        ->assertSee(route('my-bookings.pdf', $this->booking));

    $response = $this->get(route('my-bookings.pdf', $this->booking))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload("reserva-{$this->booking->id}.pdf");

    expect($response->getContent())->toStartWith('%PDF-');
});

test('the document has the booking data and the strictest cancellation deadline', function () {
    $data = capturePdfData('pdf.booking', fn () => $this->actingAs($this->owner)->get(route('my-bookings.pdf', $this->booking)));

    $this->view('pdf.booking', $data)
        ->assertSee('Confirmación de reserva')
        ->assertSee('Marta Miembro')
        ->assertSee('Calle Mayor 1')
        ->assertSee('Sala Azul')
        ->assertSee('Sala Roja')
        ->assertSee('08:00–10:00')
        ->assertSee('6,00 €')
        ->assertSee('9,00 €')
        ->assertSee('Se puede cancelar hasta el 08/12/2026 a las 09:00.');
});

test('in English when the user has chosen it', function () {
    $this->owner->update(['locale' => 'en']);
    $data = capturePdfData('pdf.booking', fn () => $this->actingAs($this->owner->fresh())->get(route('my-bookings.pdf', $this->booking)));

    $this->view('pdf.booking', $data)->assertSee('Booking confirmation')->assertSee('9.00 €')->assertSee('It can be cancelled until 08/12/2026 at 09:00.');
});

test('a booking without payment has no confirmation', function (BookingStatus $status) {
    $this->booking->update(['status' => $status]);

    $this->actingAs($this->owner)->get(route('my-bookings.show', $this->booking))->assertDontSee(route('my-bookings.pdf', $this->booking));
    $this->get(route('my-bookings.pdf', $this->booking))
        ->assertRedirect(route('my-bookings.show', $this->booking))
        ->assertSessionHas('error', 'Solo las reservas confirmadas o completadas tienen confirmación en PDF.');
})->with([BookingStatus::PendingPayment, BookingStatus::Cancelled, BookingStatus::Expired]);

test('the same people who see the detail can download it', function (RoleName $role, int $status) {
    $this->actingAs(userWithRole($role))->get(route('my-bookings.pdf', $this->booking))->assertStatus($status);
})->with([
    'otro usuario' => [RoleName::Member, 403],
    'responsable de otro espacio' => [RoleName::SpaceManager, 403],
    'recepción' => [RoleName::Reception, 200],
    'administrador' => [RoleName::Admin, 200],
]);

test('a guest goes to the login', function () {
    $this->get(route('my-bookings.pdf', $this->booking))->assertRedirect(route('login'));
});

test('the booking of a deleted user still has its confirmation', function () {
    $this->owner->delete();

    $this->actingAs(userWithRole(RoleName::Admin))->get(route('my-bookings.pdf', $this->booking))->assertOk();
});
