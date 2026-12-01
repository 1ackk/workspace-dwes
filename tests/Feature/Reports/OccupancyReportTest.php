<?php

use App\Enums\RoleName;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\Space;
use App\Services\Occupancy\OccupancyReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->admin = userWithRole(RoleName::Admin);
    $this->manager = userWithRole(RoleName::SpaceManager);

    // Dos espacios de 08:00 a 20:00 (12 h al día) de responsables distintos.
    $this->ownSpace = Space::factory()->create(['name' => 'Planta Baja', 'manager_id' => $this->manager->id]);
    $this->otherSpace = Space::factory()->create(['name' => 'Planta Alta', 'manager_id' => userWithRole(RoleName::SpaceManager)->id]);

    $this->busy = Resource::factory()->for($this->ownSpace)->create(['name' => 'Sala Azul']);
    $this->idle = Resource::factory()->for($this->ownSpace)->create(['name' => 'Sala Verde']);
    $this->foreign = Resource::factory()->for($this->otherSpace)->create(['name' => 'Sala Roja']);

    // Sala Azul: 2 h el lunes 2 y 3 h el martes 3 (5 de 24 h). Sala Roja: 8 h el lunes (8 de 24 h).
    Booking::factory()->confirmed()->withSlot($this->busy, Carbon::parse('2026-11-02 10:00'), Carbon::parse('2026-11-02 12:00'))->create();
    Booking::factory()->confirmed()->withSlot($this->busy, Carbon::parse('2026-11-03 11:00'), Carbon::parse('2026-11-03 14:00'))->create();
    Booking::factory()->confirmed()->withSlot($this->foreign, Carbon::parse('2026-11-02 09:00'), Carbon::parse('2026-11-02 17:00'))->create();

    // No cuentan: una cancelada y una fuera del periodo.
    Booking::factory()->cancelled()->withSlot($this->idle, Carbon::parse('2026-11-02 10:00'), Carbon::parse('2026-11-02 18:00'))->create();
    Booking::factory()->confirmed()->withSlot($this->idle, Carbon::parse('2026-11-05 10:00'), Carbon::parse('2026-11-05 18:00'))->create();
});

function occupancyReport($user, ?int $spaceId = null): OccupancyReport
{
    return OccupancyReport::build($user, Carbon::parse('2026-11-02'), Carbon::parse('2026-11-03'), $spaceId);
}

describe('data', function () {
    test('totals, subtotals per space and bookings come from the real bookings', function () {
        $report = occupancyReport($this->admin);

        expect($report->bookedHours)->toBe(13.0)
            ->and($report->availableHours)->toBe(72.0)
            ->and($report->percentage())->toBe(18.06)
            ->and($report->bookings)->toBe(3)
            ->and(array_column($report->spaces, 'space'))->toBe(['Planta Baja', 'Planta Alta'])
            ->and($report->spaces[0]['booked'])->toBe(5.0)
            ->and($report->spaces[0]['available'])->toBe(48.0)
            ->and($report->spaces[1]['booked'])->toBe(8.0);
    });

    test('the ranking orders the busiest resources and leaves out the ones without bookings', function () {
        $names = array_map(fn (array $row) => $row['resource']->name, occupancyReport($this->admin)->top);

        expect($names)->toBe(['Sala Roja', 'Sala Azul']);
    });

    test('the daily breakdown has one row per day, last day included', function () {
        $days = occupancyReport($this->admin)->days;

        expect($days)->toHaveCount(2)
            ->and($days[0]['day']->toDateString())->toBe('2026-11-02')
            ->and($days[0]['booked'])->toBe(10.0)
            ->and($days[0]['available'])->toBe(36.0)
            ->and($days[1]['booked'])->toBe(3.0);
    });

    test('a manager only gets their own spaces', function () {
        $report = occupancyReport($this->manager);

        expect(array_column($report->spaces, 'space'))->toBe(['Planta Baja'])
            ->and($report->bookedHours)->toBe(5.0)
            ->and($report->availableHours)->toBe(48.0);
    });

    test('a manager cannot get a foreign space even passing its id', function () {
        expect(occupancyReport($this->manager, $this->otherSpace->id)->spaces)->toBe([]);
    });

    test('can be limited to one space', function () {
        expect(array_column(occupancyReport($this->admin, $this->otherSpace->id)->spaces, 'space'))->toBe(['Planta Alta']);
    });

    test('agrees with the occupancy:report command for each resource', function () {
        $this->artisan('occupancy:report', ['from' => '2026-11-02', 'to' => '2026-11-03'])
            ->expectsTable(
                ['Espacio', 'Recurso', 'Horas reservadas', 'Horas disponibles', 'Ocupación'],
                [
                    ['Planta Baja', 'Sala Azul', '5.00', '24.00', '20.83 %'],
                    ['Planta Baja', 'Sala Verde', '0.00', '24.00', '0.00 %'],
                    ['Planta Alta', 'Sala Roja', '8.00', '24.00', '33.33 %'],
                ],
            );
    });
});

describe('pdf', function () {
    test('the administrator downloads the report as a PDF', function () {
        $response = $this->actingAs($this->admin)
            ->get(route('reports.occupancy.pdf', ['from' => '2026-11-02', 'to' => '2026-11-03']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('ocupacion-2026-11-02-a-2026-11-03.pdf');

        expect(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-');
    });

    test('the PDF view has the summary, the sections with subtotals, the ranking and the days', function () {
        $html = view('pdf.occupancy', [
            'report' => occupancyReport($this->admin),
            'space' => null,
            'user' => $this->admin,
            'generatedAt' => now(),
        ])->render();

        expect($html)->toContain('13,00 h')
            ->toContain('72,00 h')
            ->toContain('18,06 %')
            ->toContain('Subtotal Planta Baja')
            ->toContain('Subtotal Planta Alta')
            ->toContain('Recursos más ocupados')
            ->toContain('Sala Verde')
            ->toContain('02/11/2026')
            ->toContain('03/11/2026')
            ->toContain('counter(pages)');
    });

    test('the accountant and the manager can download it too', function (RoleName $role) {
        $this->actingAs(userWithRole($role))
            ->get(route('reports.occupancy.pdf', ['from' => '2026-11-02', 'to' => '2026-11-03']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    })->with([
        'contable' => RoleName::Accountant,
        'responsable' => RoleName::SpaceManager,
    ]);
});

describe('form and validation', function () {
    test('the form offers the spaces of the user and last month by default', function () {
        $this->actingAs($this->manager)
            ->get(route('reports.occupancy'))
            ->assertOk()
            ->assertSee('Planta Baja')
            ->assertDontSee('Planta Alta')
            ->assertSee('value="2026-11-01"', false)
            ->assertSee('value="2026-11-30"', false)
            ->assertSee(route('reports.occupancy.pdf'));
    });

    test('rejects an invalid period with messages in Spanish', function (array $query, string $field, string $message) {
        $this->actingAs($this->admin)
            ->get(route('reports.occupancy.pdf', $query))
            ->assertRedirect(route('reports.occupancy'))
            ->assertSessionHasErrors([$field => $message]);
    })->with([
        'sin desde' => [['to' => '2026-11-03'], 'from', 'Indica el primer día del periodo.'],
        'sin hasta' => [['from' => '2026-11-02'], 'to', 'Indica el último día del periodo.'],
        'fecha imposible' => [['from' => '2026-02-31', 'to' => '2026-03-03'], 'from', 'La fecha inicial no es válida.'],
        'al revés' => [['from' => '2026-11-03', 'to' => '2026-11-02'], 'to', 'La fecha final no puede ser anterior a la inicial.'],
        'demasiado largo' => [['from' => '2026-01-01', 'to' => '2026-12-31'], 'to', 'El periodo no puede pasar de 92 días.'],
        'espacio raro' => [['from' => '2026-11-02', 'to' => '2026-11-03', 'space' => 'abc'], 'space', 'El espacio no es válido.'],
    ]);

    test('92 days is the limit and is accepted', function () {
        $this->actingAs($this->admin)
            ->get(route('reports.occupancy.pdf', ['from' => '2026-09-01', 'to' => '2026-12-01']))
            ->assertOk();
    });

    test('a manager cannot ask for the report of a foreign space', function () {
        $this->actingAs($this->manager)
            ->get(route('reports.occupancy.pdf', ['from' => '2026-11-02', 'to' => '2026-11-03', 'space' => $this->otherSpace->id]))
            ->assertRedirect(route('reports.occupancy'))
            ->assertSessionHasErrors(['space' => 'No puedes consultar ese espacio.']);
    });
});

describe('access', function () {
    test('roles without reports.view receive a 403', function (RoleName $role) {
        $user = userWithRole($role);

        $this->actingAs($user)->get(route('reports.occupancy'))->assertForbidden();
        $this->actingAs($user)->get(route('reports.occupancy.pdf', ['from' => '2026-11-02', 'to' => '2026-11-03']))->assertForbidden();
    })->with([
        'usuario' => RoleName::Member,
        'recepción' => RoleName::Reception,
    ]);

    test('a guest goes to the login', function () {
        $this->get(route('reports.occupancy'))->assertRedirect(route('login'));
    });

    test('the manager, accounting and admin pages link to the report', function (RoleName $role, string $page) {
        $this->actingAs(userWithRole($role))
            ->get(route($page))
            ->assertSee(route('reports.occupancy'));
    })->with([
        'responsable' => [RoleName::SpaceManager, 'manager.index'],
        'contable' => [RoleName::Accountant, 'accounting.index'],
        'administrador' => [RoleName::Admin, 'admin.index'],
    ]);
});
