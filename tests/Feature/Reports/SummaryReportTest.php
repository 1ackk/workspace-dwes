<?php

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Models\Incident;
use App\Models\Invoice;
use App\Models\Resource;
use App\Models\Space;
use App\Services\Summary\SpaceSummary;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->admin = userWithRole(RoleName::Admin);
    $this->manager = userWithRole(RoleName::SpaceManager);

    $hours = ['opens_at' => '08:00', 'closes_at' => '20:00'];
    $this->ownSpace = Space::factory()->create(['name' => 'Planta Baja', 'manager_id' => $this->manager->id, ...$hours]);
    $this->otherSpace = Space::factory()->create(['name' => 'Planta Alta', ...$hours]);
    $this->blue = Resource::factory()->for($this->ownSpace)->create(['name' => 'Sala Azul']);
    $this->red = Resource::factory()->for($this->otherSpace)->create(['name' => 'Sala Roja']);

    // Periodo 10 y 11 de noviembre (24 h por recurso). Una reserva usa los dos espacios.
    $this->shared = paidBooking([[$this->blue, '2026-11-10 10:00', 3, '30.10'], [$this->red, '2026-11-10 10:00', 2, '50.20']]);
    $this->single = paidBooking([[$this->blue, '2026-11-11 18:00', 2, '20.05']], ['status' => BookingStatus::Completed]);
    // No generan ingresos: cancelada, pendiente de pago (sí ocupa) y fuera del periodo.
    paidBooking([[$this->blue, '2026-11-10 15:00', 1, '99.00']], ['status' => BookingStatus::Cancelled]);
    paidBooking([[$this->red, '2026-11-11 10:00', 1, '99.00']], ['status' => BookingStatus::PendingPayment, 'expires_at' => now()->addMinutes(10)]);
    paidBooking([[$this->blue, '2026-11-12 10:00', 1, '99.00']]);
    // Periodo anterior (8 y 9 de noviembre).
    paidBooking([[$this->blue, '2026-11-09 10:00', 1, '10.00']]);

    Incident::factory()->for($this->blue)->create(['created_at' => '2026-11-10 12:00', 'status' => 'resolved', 'resolved_at' => '2026-11-10 15:00']);
    Incident::factory()->for($this->blue)->count(2)->create(['created_at' => '2026-11-08 12:00']);
});

/**
 * @param  list<array{0: App\Models\Resource, 1: string, 2: int, 3: string}>  $slots  Recurso, inicio, horas y precio.
 * @param  array<string, mixed>  $attributes
 */
function paidBooking(array $slots, array $attributes = []): Booking
{
    $factory = Booking::factory()->confirmed();

    foreach ($slots as [$resource, $start, $hours]) {
        $factory = $factory->withSlot($resource, Carbon::parse($start), Carbon::parse($start)->addHours($hours));
    }

    $booking = $factory->create($attributes);

    foreach ($slots as [$resource, $start, $hours, $price]) {
        BookingResource::query()->where('booking_id', $booking->id)->where('resource_id', $resource->id)->update(['precio_final' => $price]);
    }

    return $booking;
}

function twoDaySummary($user, ?int $spaceId = null): SpaceSummary
{
    return SpaceSummary::build($user, Carbon::parse('2026-11-10'), Carbon::parse('2026-11-11'), $spaceId);
}

const TWO_DAYS = ['from' => '2026-11-10', 'to' => '2026-11-11'];

describe('data', function () {
    test('the previous period has the same days, just before', function () {
        $report = twoDaySummary($this->admin);

        expect($report->previousFrom->toDateString())->toBe('2026-11-08')
            ->and($report->previousTo->toDateString())->toBe('2026-11-09');
    });

    test('revenue adds the paid slots of each space, not the total of the booking', function () {
        $report = twoDaySummary($this->admin);

        expect(array_column($report->spaces, 'space'))->toBe(['Planta Baja', 'Planta Alta'])
            ->and($report->spaces[0]['current']->revenue)->toBe(5015)
            ->and($report->spaces[1]['current']->revenue)->toBe(5020)
            ->and($report->current->revenue)->toBe(10035)
            ->and($report->previous->revenue)->toBe(1000);
    });

    test('a booking in two spaces counts in both but once in the total', function () {
        $report = twoDaySummary($this->admin);

        expect($report->spaces[0]['current']->bookings)->toBe(2)
            ->and($report->spaces[1]['current']->bookings)->toBe(1)
            ->and($report->current->bookings)->toBe(2);
    });

    test('occupancy and incidents are the ones of their own reports', function () {
        $space = twoDaySummary($this->admin)->spaces[0];

        expect($space['current']->bookedHours)->toBe(5.0)
            ->and($space['current']->occupancy())->toBe(20.83)
            ->and($space['current']->revenuePerAvailableHour())->toBe(2.09)
            ->and($space['current']->incidents)->toBe(1)
            ->and($space['current']->resolutionHours)->toBe(3.0)
            ->and($space['previous']->incidents)->toBe(2)
            ->and($space['previous']->resolutionHours)->toBeNull()
            ->and($space['rows'][0]['revenue'])->toBe(5015)
            ->and($space['rows'][0]['incidents'])->toBe(1);
    });

    test('invoiced revenue is told apart', function () {
        $this->single->forceFill(['invoice_id' => Invoice::factory()->create()->id])->save();

        expect(twoDaySummary($this->admin)->current->invoiced)->toBe(2005);
    });

    test('the manager only gets the part of their spaces', function () {
        $report = twoDaySummary($this->manager);

        expect(array_column($report->spaces, 'space'))->toBe(['Planta Baja'])
            ->and($report->current->revenue)->toBe(5015)
            ->and(twoDaySummary($this->manager, $this->otherSpace->id)->spaces)->toBe([])
            ->and(twoDaySummary($this->admin, $this->otherSpace->id)->current->revenue)->toBe(5020);
    });
});

describe('pdf', function () {
    test('downloads a real PDF with the period in its name', function () {
        $response = $this->actingAs($this->manager)
            ->get(route('reports.summary.pdf', TWO_DAYS))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('resumen-2026-11-10-a-2026-11-11.pdf');

        expect($response->getContent())->toStartWith('%PDF-');
    });

    test('the document compares both periods and has a section per space', function () {
        $data = capturePdfData('pdf.summary', fn () => $this->actingAs($this->admin)->get(route('reports.summary.pdf', TWO_DAYS)));

        $this->view('pdf.summary', $data)
            ->assertSeeInOrder(['Comparación con el periodo anterior', '100,35 €', '10,00 €', '+90,35 €', 'Espacios', 'Planta Baja', 'Planta Alta', 'Subtotal Planta Baja', 'Subtotal Planta Alta'])
            ->assertSee('08/11/2026 – 09/11/2026');
    });

    test('a manager without resources gets an empty document, not an error', function () {
        $this->actingAs(userWithRole(RoleName::SpaceManager))->get(route('reports.summary.pdf', TWO_DAYS))->assertOk();
    });
});
