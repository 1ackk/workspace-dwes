<?php

namespace App\Services\Incidents;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Models\User;
use App\Services\Occupancy\OccupancyReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Datos del informe de incidencias por periodo (sprint 7, PDF complejo).
 *
 * Cuentan las incidencias abiertas en el periodo (created_at), con el estado que tienen hoy. Aparte
 * van las que siguen sin resolver aunque sean anteriores: son las que hay que atender.
 *
 * Los periodos son de días completos, incluido el último, como en OccupancyReport.
 */
readonly class IncidentReport
{
    /** Incidencias que siguen pendientes que caben en la lista; el total se dice aparte. */
    public const PENDING_LIMIT = 10;

    /**
     * @param  Collection<int, Incident>  $incidents  Las del periodo, por fecha.
     * @param  array<int, array<string, mixed>>  $spaces  Por espacio: space (nombre), rows (resource y stats) y stats.
     * @param  array<int, array<string, mixed>>  $top  Los 5 recursos con más incidencias: resource y stats.
     * @param  Collection<int, Incident>  $pending  Las más antiguas sin resolver, del periodo o anteriores.
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public Collection $incidents,
        public IncidentStats $stats,
        public array $spaces,
        public array $top,
        public Collection $pending,
        public int $pendingTotal,
    ) {}

    public static function build(User $user, CarbonInterface $from, CarbonInterface $to, ?int $spaceId = null): self
    {
        $from = CarbonImmutable::parse($from->format('Y-m-d'), config('app.timezone'))->startOfDay();
        $to = CarbonImmutable::parse($to->format('Y-m-d'), config('app.timezone'))->startOfDay();
        $end = $to->addDay();

        $incidents = self::visibleTo($user, $spaceId)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $end)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $pending = self::visibleTo($user, $spaceId)
            ->whereIn('status', [IncidentStatus::Open, IncidentStatus::InProgress])
            ->where('created_at', '<', $end);

        $resources = $incidents
            ->groupBy('resource_id')
            ->map(fn (Collection $group) => [
                'resource' => $group->firstOrFail()->resource,
                'stats' => IncidentStats::of($group),
            ]);

        return new self(
            from: $from,
            to: $to,
            incidents: $incidents,
            stats: IncidentStats::of($incidents),
            spaces: $incidents
                ->groupBy(fn (Incident $incident) => $incident->resource->space_id)
                ->sortKeys()
                ->map(fn (Collection $group, int $id) => [
                    'space' => $group->firstOrFail()->resource->space->name,
                    'rows' => $resources
                        ->filter(fn (array $row) => $row['resource']->space_id === $id)
                        ->sortBy(fn (array $row) => $row['resource']->name)
                        ->values()
                        ->all(),
                    'stats' => IncidentStats::of($group),
                ])
                ->values()
                ->all(),
            top: $resources
                ->sortBy([
                    fn (array $a, array $b) => $b['stats']->total <=> $a['stats']->total,
                    fn (array $a, array $b) => $a['resource']->name <=> $b['resource']->name,
                ])
                ->take(5)
                ->values()
                ->all(),
            pending: $pending->clone()->orderBy('created_at')->orderBy('id')->limit(self::PENDING_LIMIT)->get(),
            pendingTotal: $pending->count(),
        );
    }

    /**
     * Las de los espacios cuyos informes puede sacar $user, con todo lo que pinta el PDF. El autor
     * puede estar dado de baja: su incidencia sigue siendo suya.
     *
     * @return Builder<Incident>
     */
    private static function visibleTo(User $user, ?int $spaceId): Builder
    {
        return Incident::query()
            ->with(['resource.space', 'user' => fn ($query) => $query->withTrashed()])
            ->whereHas('resource', fn (Builder $query) => $query
                ->whereIn('space_id', OccupancyReport::spacesFor($user)->select('id'))
                ->when($spaceId !== null, fn (Builder $query) => $query->where('space_id', $spaceId)));
    }
}
