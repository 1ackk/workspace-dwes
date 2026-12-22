<?php

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Livewire\MyBookings;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

function bookingOf(User $owner, string $resourceName = 'Sala Azul'): Booking
{
    $resource = Resource::factory()->create(['name' => $resourceName, 'hourly_rate' => 10]);
    $start = Carbon::parse('2026-12-01 10:00');

    return Booking::factory()->confirmed()
        ->for($owner, 'user')
        ->withSlot($resource, $start, $start->copy()->addHours(2))
        ->create();
}

/**
 * Fechas de las reservas que muestra el componente con esos filtros, en el orden del listado.
 */
function filteredDates($test, array $filter): array
{
    return Livewire::actingAs($test->user)
        ->test(MyBookings::class, [])
        ->set($filter)
        ->get('bookings')
        ->getCollection()
        ->map(fn (Booking $booking) => $booking->date->toDateString())
        ->all();
}

test('a user sees only their bookings with date, resources, status and total', function () {
    $user = userWithRole(RoleName::Member);
    bookingOf($user);
    bookingOf(userWithRole(RoleName::Member), 'Sala Ajena');

    $this->actingAs($user)
        ->get(route('my-bookings.index'))
        ->assertOk()
        ->assertSee('01/12/2026')
        ->assertSee('Sala Azul')
        ->assertSee('Confirmada')
        ->assertSee('20,00 €')
        ->assertDontSee('Sala Ajena');
});

test('the list is paginated', function () {
    $user = userWithRole(RoleName::Member);
    Booking::factory()->count(11)->for($user, 'user')->create();

    $this->actingAs($user)
        ->get(route('my-bookings.index'))
        ->assertOk()
        ->assertSeeLivewire(MyBookings::class);

    $bookings = Livewire::actingAs($user)->test(MyBookings::class)->get('bookings');

    expect($bookings->count())->toBe(10)->and($bookings->total())->toBe(11);
});

test('the list and the detail load their relations eagerly', function () {
    $user = userWithRole(RoleName::Member);
    $booking = bookingOf($user);
    bookingOf($user, 'Sala Verde');

    Model::preventLazyLoading();

    Livewire::actingAs($user)->test(MyBookings::class)->assertSee('Sala Verde');
    $this->actingAs($user)->get(route('my-bookings.show', $booking))->assertOk();
});

test('shows the empty state', function () {
    $this->actingAs(userWithRole(RoleName::Member))
        ->get(route('my-bookings.index'))
        ->assertOk()
        ->assertSee(__('No hay reservas que mostrar.'));
});

describe('filters', function () {
    beforeEach(function () {
        $this->user = userWithRole(RoleName::Member);

        foreach (['2026-12-01', '2026-12-10', '2026-12-20'] as $date) {
            Booking::factory()->for($this->user, 'user')->create(['date' => $date]);
        }
    });

    test('shows the date and status fields, bound to the component', function () {
        $this->actingAs($this->user)
            ->get(route('my-bookings.index'))
            ->assertOk()
            ->assertSee('wire:model.live="from"', false)
            ->assertSee('wire:model.live="to"', false)
            ->assertSee('wire:model.live="status"', false)
            ->assertSee('type="date"', false);
    });

    test('filters from a date, including it', function () {
        expect(filteredDates($this, ['from' => '2026-12-10']))->toBe(['2026-12-20', '2026-12-10']);
    });

    test('filters up to a date, including it, without a start date', function () {
        expect(filteredDates($this, ['to' => '2026-12-10']))->toBe(['2026-12-10', '2026-12-01']);
    });

    test('filters between two dates', function () {
        expect(filteredDates($this, ['from' => '2026-12-05', 'to' => '2026-12-15']))->toBe(['2026-12-10']);
    });

    test('filters by status', function () {
        Booking::factory()->cancelled()->for($this->user, 'user')->create(['date' => '2026-12-15']);

        expect(filteredDates($this, ['status' => BookingStatus::Cancelled->value]))->toBe(['2026-12-15']);
    });

    test('reads the filters from the URL, so a link with ?from= still works', function () {
        Livewire::withQueryParams(['from' => '2026-12-05'])
            ->actingAs($this->user)
            ->test(MyBookings::class)
            ->assertSet('from', '2026-12-05')
            ->assertSee('10/12/2026')
            ->assertDontSee('01/12/2026');
    });

    test('a filter goes back to page 1', function () {
        Booking::factory()->count(11)->for($this->user, 'user')->create(['date' => '2026-12-25']);

        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->call('nextPage')
            ->assertSet('paginators.page', 2)
            ->set('from', '2026-12-20')
            ->assertSet('paginators.page', 1);
    });

    test('clears the filters', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', '2026-12-20')
            ->set('to', '2026-12-01')
            ->assertHasErrors('to')
            ->call('clearFilters')
            ->assertSet('from', '')
            ->assertSet('to', '')
            ->assertHasNoErrors()
            ->assertSee('01/12/2026');
    });

    test('never includes bookings of other users', function () {
        Booking::factory()->create(['date' => '2026-12-10']);

        expect(filteredDates($this, ['from' => '2026-12-10', 'to' => '2026-12-10']))->toBe(['2026-12-10']);
    });

    test('says when no booking matches the filter', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', '2027-01-01')
            ->assertSee(__('No hay reservas que cumplan el filtro.'));
    });

    test('rejects a range that ends before it starts, shows the error and ignores that filter', function () {
        $component = Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', '2026-12-10')
            ->set('to', '2026-12-01')
            ->assertHasErrors(['to' => __('La fecha final no puede ser anterior a la inicial.')])
            ->assertSee(__('La fecha final no puede ser anterior a la inicial.'));

        // "hasta" no se aplica; "desde" sí.
        expect($component->get('bookings')->getCollection()->map(fn (Booking $b) => $b->date->toDateString())->all())
            ->toBe(['2026-12-20', '2026-12-10']);
    });

    test('fixing the start date clears the error of the end date', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', '2026-12-10')
            ->set('to', '2026-12-01')
            ->assertHasErrors('to')
            ->set('from', '2026-11-01')
            ->assertHasNoErrors();
    });

    test('rejects an invalid date without breaking the list', function (string $date) {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', $date)
            ->assertHasErrors(['from' => __('La fecha inicial no es válida.')])
            ->assertSee('01/12/2026');
    })->with(['ayer', '2026-02-31', '10/12/2026']);

    test('a start date that is not valid does not give a misleading range error', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('from', 'ayer')
            ->set('to', '2026-12-01')
            ->assertHasErrors('from')
            ->assertHasNoErrors('to');
    });

    test('rejects an unknown status', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->set('status', 'regalada')
            ->assertHasErrors(['status' => __('El estado no es válido.')])
            ->assertSee('01/12/2026');
    });

    test('an invalid filter in the URL shows its error instead of a 500', function () {
        $this->actingAs($this->user)
            ->get(route('my-bookings.index', ['from' => '2026-12-20', 'to' => '2026-12-01']))
            ->assertOk()
            ->assertSee(__('La fecha final no puede ser anterior a la inicial.'));
    });

    test('shows a loading state while the list is refreshed', function () {
        Livewire::actingAs($this->user)
            ->test(MyBookings::class)
            ->assertSeeHtml('wire:loading.delay')
            ->assertSee(__('Cargando…'));
    });
});

test('the navigation links to my bookings', function () {
    $this->actingAs(userWithRole(RoleName::Member))
        ->get(route('home'))
        ->assertSee(route('my-bookings.index'));
});

test('a user sees the detail of their booking', function () {
    $user = userWithRole(RoleName::Member);
    $booking = bookingOf($user);

    $this->actingAs($user)
        ->get(route('my-bookings.show', $booking))
        ->assertOk()
        ->assertSee('Sala Azul')
        ->assertSee('20,00 €');
});

test('the detail of another user booking returns 403', function () {
    $booking = bookingOf(userWithRole(RoleName::Member));

    $this->actingAs(userWithRole(RoleName::Member))
        ->get(route('my-bookings.show', $booking))
        ->assertForbidden();
});

test('an accountant sees their bookings and gets 403 on another one', function () {
    $accountant = userWithRole(RoleName::Accountant);
    $own = bookingOf($accountant);
    $other = bookingOf(userWithRole(RoleName::Member), 'Sala Ajena');

    $this->actingAs($accountant)
        ->get(route('my-bookings.index'))
        ->assertOk()
        ->assertSee('Sala Azul')
        ->assertDontSee('Sala Ajena');

    $this->actingAs($accountant)->get(route('my-bookings.show', $own))->assertOk();
    $this->actingAs($accountant)->get(route('my-bookings.show', $other))->assertForbidden();
});

test('a guest goes to the login', function () {
    $booking = bookingOf(userWithRole(RoleName::Member));

    $this->get(route('my-bookings.index'))->assertRedirect(route('login'));
    $this->get(route('my-bookings.show', $booking))->assertRedirect(route('login'));
});

describe('cancel', function () {
    beforeEach(function () {
        Carbon::setTestNow('2026-11-20 09:00:00');
        $this->user = userWithRole(RoleName::Member);
        $this->booking = bookingOf($this->user);
    });

    test('the owner cancels in time and the slot is free again', function () {
        Livewire::actingAs($this->user)->test(MyBookings::class)
            ->assertSeeHtml("cancelBooking({$this->booking->id})")
            ->call('cancelBooking', $this->booking->id)
            ->assertSee('Reserva cancelada. Te hemos enviado un correo.')
            ->assertDontSeeHtml("cancelBooking({$this->booking->id})");

        expect($this->booking->fresh()->status)->toBe(BookingStatus::Cancelled);
    });

    test('too late: there is no button and the action explains why', function () {
        Carbon::setTestNow('2026-12-01 09:59:00');

        Livewire::actingAs($this->user)->test(MyBookings::class)
            ->assertDontSeeHtml("cancelBooking({$this->booking->id})")
            ->call('cancelBooking', $this->booking->id)
            ->assertSee('Solo se puede cancelar con');

        expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
    });

    test('the booking of another user does not exist here', function () {
        Livewire::actingAs(userWithRole(RoleName::Member))->test(MyBookings::class)
            ->call('cancelBooking', $this->booking->id)
            ->assertNotFound();
    });

    test('a role without the permission gets no button and a 403', function () {
        $accountant = userWithRole(RoleName::Accountant);
        $booking = bookingOf($accountant);

        Livewire::actingAs($accountant)->test(MyBookings::class)
            ->assertDontSeeHtml("cancelBooking({$booking->id})")
            ->call('cancelBooking', $booking->id)
            ->assertForbidden();
    });
});
