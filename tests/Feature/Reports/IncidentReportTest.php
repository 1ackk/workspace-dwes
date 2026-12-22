<?php

use App\Enums\IncidentStatus;
use App\Enums\RoleName;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\Space;
use App\Services\Incidents\IncidentReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->admin = userWithRole(RoleName::Admin);
    $this->manager = userWithRole(RoleName::SpaceManager);

    $this->ownSpace = Space::factory()->create(['name' => 'Planta Baja', 'manager_id' => $this->manager->id]);
    $this->otherSpace = Space::factory()->create(['name' => 'Planta Alta']);
    $this->blue = Resource::factory()->for($this->ownSpace)->create(['name' => 'Sala Azul']);
    $this->green = Resource::factory()->for($this->ownSpace)->create(['name' => 'Sala Verde']);
    $this->red = Resource::factory()->for($this->otherSpace)->create(['name' => 'Sala Roja']);

    // Noviembre: tres en Sala Azul (una resuelta en 2 h y otra cerrada en 6 h) y una en Sala Roja.
    reportedIncident($this->blue, 'Proyector roto', '2026-11-02 10:00', IncidentStatus::Resolved, '2026-11-02 12:00');
    reportedIncident($this->blue, 'Luz fundida', '2026-11-03 10:00', IncidentStatus::Closed, '2026-11-03 16:00');
    reportedIncident($this->blue, 'Puerta atascada', '2026-11-30 23:30', IncidentStatus::Open);
    reportedIncident($this->red, 'Silla rota', '2026-11-10 10:00', IncidentStatus::InProgress);
    // Fuera del periodo: una anterior sin resolver, otra anterior resuelta y otra posterior.
    reportedIncident($this->green, 'Gotera antigua', '2026-10-01 10:00', IncidentStatus::Open);
    reportedIncident($this->green, 'Ya arreglada', '2026-10-02 10:00', IncidentStatus::Resolved, '2026-10-03 10:00');
    reportedIncident($this->green, 'De diciembre', '2026-12-01 00:00', IncidentStatus::Open);
});

function reportedIncident(Resource $resource, string $title, string $openedAt, IncidentStatus $status, ?string $resolvedAt = null): Incident
{
    return Incident::factory()->for($resource)->create([
        'title' => $title,
        'status' => $status,
        'created_at' => $openedAt,
        'resolved_at' => $resolvedAt,
    ]);
}

function novemberIncidents($user, ?int $spaceId = null): IncidentReport
{
    return IncidentReport::build($user, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), $spaceId);
}

const NOVEMBER = ['from' => '2026-11-01', 'to' => '2026-11-30'];

describe('data', function () {
    test('counts the incidents opened in the period, last day included, by status', function () {
        $report = novemberIncidents($this->admin);

        expect($report->incidents->pluck('title')->all())->toBe(['Proyector roto', 'Luz fundida', 'Silla rota', 'Puerta atascada'])
            ->and($report->stats->total)->toBe(4)
            ->and($report->stats->byStatus)->toBe(['open' => 1, 'in_progress' => 1, 'resolved' => 1, 'closed' => 1])
            ->and($report->stats->pending())->toBe(2)
            ->and($report->stats->averageHours)->toBe(4.0);
    });

    test('subtotals per space and resource add up to the total', function () {
        $spaces = novemberIncidents($this->admin)->spaces;

        expect(array_column($spaces, 'space'))->toBe(['Planta Baja', 'Planta Alta'])
            ->and($spaces[0]['stats']->total)->toBe(3)
            ->and($spaces[0]['rows'][0]['resource']->name)->toBe('Sala Azul')
            ->and($spaces[1]['stats']->total)->toBe(1)
            ->and($spaces[1]['stats']->averageHours)->toBeNull();
    });

    test('the ranking orders the resources by number of incidents', function () {
        expect(array_map(fn (array $row) => $row['resource']->name, novemberIncidents($this->admin)->top))->toBe(['Sala Azul', 'Sala Roja']);
    });

    test('the pending list includes the ones from before the period, oldest first', function () {
        $report = novemberIncidents($this->admin);

        expect($report->pending->pluck('title')->all())->toBe(['Gotera antigua', 'Silla rota', 'Puerta atascada'])
            ->and($report->pendingTotal)->toBe(3);
    });

    test('the pending list is cut but its total is not', function () {
        Incident::factory()->count(IncidentReport::PENDING_LIMIT)->for($this->blue)->create(['created_at' => '2026-11-15 10:00']);

        $report = novemberIncidents($this->admin);

        expect($report->pending)->toHaveCount(IncidentReport::PENDING_LIMIT)
            ->and($report->pendingTotal)->toBe(IncidentReport::PENDING_LIMIT + 3);
    });

    test('the manager only gets their spaces, also when asking for a foreign one', function () {
        expect(novemberIncidents($this->manager)->stats->total)->toBe(3)
            ->and(novemberIncidents($this->manager, $this->otherSpace->id)->stats->total)->toBe(0)
            ->and(novemberIncidents($this->admin, $this->otherSpace->id)->stats->total)->toBe(1);
    });
});

describe('pdf', function () {
    test('downloads a real PDF with the period in its name', function () {
        $response = $this->actingAs($this->admin)
            ->get(route('reports.incidents.pdf', NOVEMBER))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('incidencias-2026-11-01-a-2026-11-30.pdf');

        expect($response->getContent())->toStartWith('%PDF-');
    });

    test('the document has every block', function () {
        $data = capturePdfData('pdf.incidents', fn () => $this->actingAs($this->admin)->get(route('reports.incidents.pdf', NOVEMBER)));

        $this->view('pdf.incidents', $data)
            ->assertSeeInOrder(['Tiempo medio de resolución', 'Por estado', 'Pendientes más antiguas', 'Gotera antigua', 'Recursos con más incidencias', 'Subtotal Planta Baja', 'Detalle de las incidencias', 'Proyector roto'])
            ->assertSee('Se muestran 3 de 3.')
            ->assertSee('4,0 h');
    });

    test('an empty period says so', function () {
        $data = capturePdfData('pdf.incidents', fn () => $this->actingAs($this->admin)->get(route('reports.incidents.pdf', ['from' => '2026-01-01', 'to' => '2026-01-31'])));

        $this->view('pdf.incidents', $data)
            ->assertSee('No se abrió ninguna incidencia en el periodo.')
            ->assertSee('No queda ninguna incidencia sin resolver.')
            ->assertDontSee('Detalle de las incidencias');
    });

    test('an incident of a deleted user keeps its author', function () {
        Incident::query()->firstWhere('title', 'Proyector roto')->user->delete();

        $this->actingAs($this->admin)->get(route('reports.incidents.pdf', NOVEMBER))->assertOk();
    });
});
