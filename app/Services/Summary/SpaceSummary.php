<?php

namespace App\Services\Summary;

use App\Enums\BookingStatus;
use App\Models\BookingResource;
use App\Models\Incident;
use App\Models\User;
use App\Services\Incidents\IncidentReport;
use App\Services\Incidents\IncidentStats;
use App\Services\Occupancy\OccupancyReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Datos del resumen del responsable (sprint 7, PDF complejo): junta la ocupación, los ingresos y las
 * incidencias de cada espacio y los compara con el periodo anterior, de los mismos días.
 *
 * No repite cálculos: la ocupación es la de OccupancyReport y las incidencias, las de IncidentReport.
 * Lo propio son los ingresos, que salen del precio_final de cada franja: el total de una reserva no
 * sirve porque puede incluir recursos de espacios de otro responsable.
 */
readonly class SpaceSummary
{
    /** Las reservas que generan ingresos: una pendiente de pago puede caducar. */
    private const PAID = [BookingStatus::Confirmed, BookingStatus::Completed];

    /**
     * @param  array<int, array<string, mixed>>  $spaces  Por espacio: space (nombre), current y previous (SpaceFigures) y rows (resource, occupancy, revenue e incidents).
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public CarbonImmutable $previousFrom,
        public CarbonImmutable $previousTo,
        public SpaceFigures $current,
        public SpaceFigures $previous,
        public array $spaces,
        public IncidentReport $incidents,
    ) {}

    public static function build(User $user, CarbonInterface $from, CarbonInterface $to, ?int $spaceId = null): self
    {
        $days = (int) CarbonImmutable::parse($from->format('Y-m-d'))->diffInDays(CarbonImmutable::parse($to->format('Y-m-d'))) + 1;
        $previousFrom = CarbonImmutable::parse($from->format('Y-m-d'))->subDays($days);
        $previousTo = CarbonImmutable::parse($from->format('Y-m-d'))->subDay();

        $occupancy = OccupancyReport::build($user, $from, $to, $spaceId);
        $before = OccupancyReport::build($user, $previousFrom, $previousTo, $spaceId);
        $incidents = IncidentReport::build($user, $from, $to, $spaceId);
        $incidentsBefore = IncidentReport::build($user, $previousFrom, $previousTo, $spaceId);
        $slots = self::paidSlots($user, $from, $to, $spaceId);
        $slotsBefore = self::paidSlots($user, $previousFrom, $previousTo, $spaceId);

        $spaces = [];

        foreach ($occupancy->spaces as $index => $group) {
            $id = $group['id'];
            $inSpace = fn (BookingResource|Incident $item): bool => $item->resource->space_id === $id;
            $spaceSlots = $slots->filter($inSpace);

            $spaces[] = [
                'space' => $group['space'],
                'current' => SpaceFigures::of($group, $spaceSlots, IncidentStats::of($incidents->incidents->filter($inSpace))),
                // Los dos informes recorren los mismos recursos en el mismo orden: el espacio coincide.
                'previous' => SpaceFigures::of(
                    $before->spaces[$index],
                    $slotsBefore->filter($inSpace),
                    IncidentStats::of($incidentsBefore->incidents->filter($inSpace)),
                ),
                'rows' => array_map(fn (array $row) => [
                    'resource' => $row['resource'],
                    'occupancy' => $row['occupancy'],
                    'revenue' => SpaceFigures::cents($spaceSlots->where('resource_id', $row['resource']->id)),
                    'incidents' => $incidents->incidents->where('resource_id', $row['resource']->id)->count(),
                ], $group['rows']),
            ];
        }

        return new self(
            from: $occupancy->from,
            to: $occupancy->to,
            previousFrom: $before->from,
            previousTo: $before->to,
            current: SpaceFigures::of(['booked' => $occupancy->bookedHours, 'available' => $occupancy->availableHours], $slots, $incidents->stats),
            previous: SpaceFigures::of(['booked' => $before->bookedHours, 'available' => $before->availableHours], $slotsBefore, $incidentsBefore->stats),
            spaces: $spaces,
            incidents: $incidents,
        );
    }

    /**
     * Franjas pagadas que empiezan en el periodo. Una franja no cruza la medianoche, así que
     * pertenece a un solo día.
     *
     * @return Collection<int, BookingResource>
     */
    private static function paidSlots(User $user, CarbonInterface $from, CarbonInterface $to, ?int $spaceId): Collection
    {
        return BookingResource::query()
            ->with(['resource', 'booking'])
            ->where('start_at', '>=', CarbonImmutable::parse($from->format('Y-m-d'), config('app.timezone')))
            ->where('start_at', '<', CarbonImmutable::parse($to->format('Y-m-d'), config('app.timezone'))->addDay())
            ->whereHas('booking', fn (Builder $query) => $query->whereIn('status', self::PAID))
            ->whereHas('resource', fn (Builder $query) => $query
                ->whereIn('space_id', OccupancyReport::spacesFor($user)->select('id'))
                ->when($spaceId !== null, fn (Builder $query) => $query->where('space_id', $spaceId)))
            ->get();
    }
}
