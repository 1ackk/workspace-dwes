<?php

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Livewire\ManageBookings;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->reception = userWithRole(RoleName::Reception);
    $this->admin = userWithRole(RoleName::Admin);
    $this->manager = userWithRole(RoleName::SpaceManager);
    $this->member = userWithRole(RoleName::Member);
    $this->member->update(['name' => 'Marta Miembro', 'email' => 'marta@workspace.test']);

    $this->space = Space::factory()->create([
        'name' => 'Planta Baja', 'manager_id' => $this->manager->id,
        'opens_at' => '08:00', 'closes_at' => '20:00', 'cancellation_notice_hours' => 24,
    ]);
    $this->room = Resource::factory()->for($this->space)->create(['name' => 'Sala Norte']);
    $this->desk = Resource::factory()->for($this->space)->create(['name' => 'Mesa Sur']);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function managedBooking(User $owner, Resource $resource, string $day = '2026-12-10', array $attributes = []): Booking
{
    return Booking::factory()->confirmed()
        ->for($owner, 'user')
        ->withSlot($resource, Carbon::parse("{$day} 10:00"), Carbon::parse("{$day} 12:00"))
        ->create(['date' => $day, ...$attributes]);
}

/**
 * @return array{resourceId: string, day: string, start: string, end: string}
 */
function bookingLine(Resource $resource, string $day = '2026-12-11', string $start = '10:00', string $end = '11:00'): array
{
    return ['resourceId' => (string) $resource->id, 'day' => $day, 'start' => $start, 'end' => $end];
}

/**
 * @return list<int>
 */
function listedBookings(User $user, array $filters = []): array
{
    return Livewire::actingAs($user)->test(ManageBookings::class)->set($filters)->get('bookings')->pluck('id')->all();
}

describe('list', function () {
    test('shows the bookings with their user and resources, without lazy loading', function () {
        managedBooking($this->member, $this->room);
        managedBooking($this->reception, $this->desk);
        Model::preventLazyLoading();

        $this->actingAs($this->reception)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSeeLivewire(ManageBookings::class)
            ->assertSee('Marta Miembro')
            ->assertSee('Planta Baja · Sala Norte, 10:00–12:00')
            ->assertSee('Nueva reserva');
    });

    test('only the roles that manage or supervise bookings can enter', function (RoleName $role, int $status) {
        $this->actingAs(userWithRole($role))->get(route('bookings.index'))->assertStatus($status);
    })->with([
        [RoleName::Admin, 200],
        [RoleName::Reception, 200],
        [RoleName::SpaceManager, 200],
        [RoleName::Member, 403],
        [RoleName::Accountant, 403],
    ]);

    test('the manager only sees the bookings of their resources, without actions', function () {
        $mine = managedBooking($this->member, $this->room);
        $other = managedBooking($this->member, Resource::factory()->create());

        expect(listedBookings($this->manager))->toBe([$mine->id])
            ->and(listedBookings($this->manager, ['search' => 'marta']))->toBe([$mine->id])
            ->and(listedBookings($this->reception))->toContain($mine->id, $other->id);

        Livewire::actingAs($this->manager)->test(ManageBookings::class)
            ->assertSee('Ver detalle')
            ->assertDontSee('Nueva reserva')
            ->assertDontSeeHtml('wire:click="edit(')
            ->assertDontSeeHtml('wire:click="cancel(');
    });

    test('filters by user, day, status and upcoming', function () {
        $past = managedBooking($this->member, $this->room, '2026-11-20', ['status' => BookingStatus::Completed]);
        $soon = managedBooking($this->member, $this->room, '2026-12-10');
        $later = managedBooking($this->admin, $this->desk, '2026-12-12', ['status' => BookingStatus::Cancelled]);

        expect(listedBookings($this->reception))->toBe([$soon->id, $later->id])
            ->and(listedBookings($this->reception, ['upcoming' => false]))->toBe([$later->id, $soon->id, $past->id])
            ->and(listedBookings($this->reception, ['dayFilter' => '2026-11-20']))->toBe([$past->id])
            ->and(listedBookings($this->reception, ['statusFilter' => 'cancelled']))->toBe([$later->id])
            ->and(listedBookings($this->reception, ['search' => ' marta@ ']))->toBe([$soon->id])
            ->and(listedBookings($this->reception, ['dayFilter' => 'no-es-fecha', 'statusFilter' => 'inventado']))->toBe([$soon->id, $later->id]);
    });

    test('a booking of a deleted user is still listed', function () {
        managedBooking($this->member, $this->room);
        $this->member->delete();

        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->assertSee('Marta Miembro')
            ->assertSee('dado de baja');
    });

    test('a filter goes back to the first page', function () {
        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('gotoPage', 2)
            ->set('statusFilter', 'confirmed')
            ->assertSet('paginators.page', 1);
    });
});

describe('create', function () {
    test('reception books several resources for a member, who then has to pay', function () {
        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('create')
            ->set('userId', (string) $this->member->id)
            ->set('lines.0', bookingLine($this->room))
            ->call('addLine')
            ->assertSet('lines.1.day', '2026-12-11')
            ->assertSet('lines.1.start', '10:00')
            ->set('lines.1.resourceId', (string) $this->desk->id)
            ->assertSee('orientativo')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('problem', null)
            ->assertSet('showForm', false)
            ->assertSee('Reserva creada para Marta Miembro. Tiene hasta las 09:15 para pagarla');

        $booking = Booking::sole();

        expect($booking->user_id)->toBe($this->member->id)
            ->and($booking->status)->toBe(BookingStatus::PendingPayment)
            ->and($booking->resources->pluck('id')->sort()->values()->all())->toBe([$this->room->id, $this->desk->id])
            ->and((float) $booking->total)->toBeGreaterThan(0);
    });

    test('an occupied slot leaves the form open with the reason', function () {
        managedBooking($this->member, $this->room, '2026-12-11');

        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('create')
            ->set('userId', (string) $this->member->id)
            ->set('lines.0', bookingLine($this->room))
            ->call('save')
            ->assertSet('showForm', true)
            ->assertSet('notice', null)
            ->assertSeeHtml('role="alert"');

        expect(Booking::count())->toBe(1);
    });

    test('validates every field with its own message', function (string $field, mixed $value, string $message) {
        $component = Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('create')
            ->set('userId', (string) $this->member->id)
            ->set('lines.0', bookingLine($this->room))
            ->set($field, $value)
            ->call('save');

        expect($component->errors()->first($field))->toBe($message)
            ->and(Booking::count())->toBe(0);
    })->with([
        'sin usuario' => ['userId', '', 'Elige para quién es la reserva.'],
        'usuario inexistente' => ['userId', '999999', 'Ese usuario no puede tener reservas.'],
        'sin recurso' => ['lines.0.resourceId', '', 'Elige un recurso.'],
        'recurso inexistente' => ['lines.0.resourceId', '999999', 'El recurso no existe o no está disponible.'],
        'sin día' => ['lines.0.day', '', 'Elige un día.'],
        'día mal escrito' => ['lines.0.day', '11/12/2026', 'El día no es válido.'],
        'día pasado' => ['lines.0.day', '2026-11-30', 'No se puede reservar un día pasado.'],
        'sin inicio' => ['lines.0.start', '', 'Indica la hora de inicio.'],
        'inicio fuera de bloque' => ['lines.0.start', '10:15', 'La hora debe ser en punto o y media (por ejemplo, 10:00 o 10:30).'],
        'sin fin' => ['lines.0.end', '', 'Indica la hora de fin.'],
        'sin franjas' => ['lines', [], 'La reserva debe incluir al menos una franja.'],
    ]);

    test('an inactive resource or a user who cannot book are rejected', function () {
        $this->room->update(['active' => false]);
        $accountant = userWithRole(RoleName::Accountant);

        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('create')
            ->set('userId', (string) $accountant->id)
            ->set('lines.0', bookingLine($this->room))
            ->call('save')
            ->assertHasErrors(['userId' => 'in', 'lines.0.resourceId' => 'exists']);
    });

    test('lines can be added up to the maximum and removed down to one', function () {
        $component = Livewire::actingAs($this->reception)->test(ManageBookings::class)->call('create');

        foreach (range(1, ManageBookings::MAX_LINES + 2) as $ignored) {
            $component->call('addLine');
        }

        $component->assertCount('lines', ManageBookings::MAX_LINES);

        foreach (range(1, ManageBookings::MAX_LINES + 2) as $ignored) {
            $component->call('removeLine', 0);
        }

        $component->assertCount('lines', 1);
    });
});

describe('update', function () {
    test('the form opens with the current slots and saving moves the booking', function () {
        $booking = managedBooking($this->member, $this->room);

        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->call('edit', $booking->id)
            ->assertSet('lines', [bookingLine($this->room, '2026-12-10', '10:00', '12:00')])
            ->assertDontSee('Para quién')
            ->set('lines.0.day', '2026-12-14')
            ->set('lines.0.resourceId', (string) $this->desk->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('problem', null)
            ->assertSee('Reserva actualizada.');

        expect($booking->fresh()->date->toDateString())->toBe('2026-12-14')
            ->and($booking->slots()->sole()->resource_id)->toBe($this->desk->id);
    });

    test('the button is only offered while the booking can be changed', function () {
        $editable = managedBooking($this->member, $this->room);
        $tooLate = managedBooking($this->member, $this->room, '2026-12-02');
        $tooLate->slots()->update(['start_at' => '2026-12-02 08:30:00']);

        Livewire::actingAs($this->reception)->test(ManageBookings::class)
            ->assertSeeHtml("edit({$editable->id})")
            ->assertDontSeeHtml("edit({$tooLate->id})")
            ->call('edit', $tooLate->id)
            ->set('lines.0.day', '2026-12-20')
            ->call('save')
            ->assertSet('showForm', true)
            ->assertSee('La reserva ya no se puede cambiar.');
    });

    test('the booking being edited cannot be swapped from the browser', function () {
        Livewire::actingAs($this->reception)->test(ManageBookings::class)->set('editingId', 1);
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('cancel and delete', function () {
    test('reception cancels with the reason shown when it is too late', function () {
        $booking = managedBooking($this->member, $this->room);
        $component = Livewire::actingAs($this->reception)->test(ManageBookings::class);

        $component->call('cancel', $booking->id)->assertSee('Reserva cancelada. Se avisa al usuario por correo.');
        expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled);

        $component->call('cancel', $booking->id)->assertSee('La reserva ya está cancelada.');
    });

    test('the administrator deletes a cancelled booking but not a live one', function () {
        $cancelled = managedBooking($this->member, $this->room, '2026-12-10', ['status' => BookingStatus::Cancelled]);
        $live = managedBooking($this->member, $this->desk);

        Livewire::actingAs($this->admin)->test(ManageBookings::class)
            ->assertSeeHtml("delete({$cancelled->id})")
            ->assertDontSeeHtml("delete({$live->id})")
            ->call('delete', $cancelled->id)
            ->assertSee('Reserva borrada.')
            ->call('delete', $live->id)
            ->assertSee('Solo se borran las reservas canceladas o caducadas.');

        $this->assertSoftDeleted($cancelled);
        $this->assertNotSoftDeleted($live);
    });

    test('an invoiced booking offers no change nor deletion', function () {
        $booking = managedBooking($this->member, $this->room);
        $booking->forceFill(['invoice_id' => Invoice::factory()->create()->id])->save();

        Livewire::actingAs($this->admin)->test(ManageBookings::class)
            ->assertDontSeeHtml("edit({$booking->id})")
            ->assertDontSeeHtml("delete({$booking->id})");
    });
});

describe('authorization of each action', function () {
    test('the manager only reads', function (string $action) {
        $booking = managedBooking($this->member, $this->room);

        Livewire::actingAs($this->manager)->test(ManageBookings::class)->call($action, $booking->id)->assertForbidden();
    })->with(['edit', 'cancel', 'delete', 'create']);

    test('reception cannot delete', function () {
        $booking = managedBooking($this->member, $this->room, '2026-12-10', ['status' => BookingStatus::Cancelled]);

        Livewire::actingAs($this->reception)->test(ManageBookings::class)->call('delete', $booking->id)->assertForbidden();
    });

    test('a booking outside the manager spaces does not exist for them', function () {
        $booking = managedBooking($this->member, Resource::factory()->create());

        Livewire::actingAs($this->manager)->test(ManageBookings::class)->call('edit', $booking->id)->assertNotFound();
    });

    test('saving checks the permission again', function () {
        $component = Livewire::actingAs($this->reception)->test(ManageBookings::class)->call('create');
        $this->reception->syncRoles([RoleName::SpaceManager->value]);

        $component->call('save')->assertForbidden();
    });
});
