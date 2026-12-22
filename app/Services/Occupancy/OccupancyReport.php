<?php

namespace App\Services\Occupancy;

use App\Enums\RoleName;
use App\Models\BookingResource;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Datos del informe de ocupación por periodo (sprint 6, PDF complejo).
 *
 * Parte del scope occupancyByPeriod (sprint 4), el mismo cálculo que el comando occupancy:report, y
 * añade lo que el PDF necesita: agrupar por espacio con subtotales, totales generales, el ranking de
 * recursos más ocupados y el desglose por día. Todo con datos reales de la base de datos.
 *
 * Los periodos son de días completos, incluido el último. El scope trabaja con [from, to).
 */
readonly class OccupancyReport
{
    /** Máximo de días por informe: el desglose diario tiene una fila por día. */
    public const MAX_DAYS = 92;

    /**
     * @param  array<int, array<string, mixed>>  $spaces  Por espacio: id, space (nombre), rows (recurso y ocupación), booked y available.
     * @param  array<int, array<string, mixed>>  $top  Los 5 recursos más ocupados: resource y occupancy.
     * @param  array<int, array<string, mixed>>  $days  Por día: day, booked y available.
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public array $spaces,
        public float $bookedHours,
        public float $availableHours,
        public int $bookings,
        public array $top,
        public array $days,
    ) {}

    /**
     * Construye el informe de los recursos que $user puede consultar (el responsable, solo los de sus
     * espacios), opcionalmente de un solo espacio. $from y $to son días; $to se incluye.
     */
    public static function build(User $user, CarbonInterface $from, CarbonInterface $to, ?int $spaceId = null): self
    {
        $from = CarbonImmutable::parse($from->format('Y-m-d'), config('app.timezone'))->startOfDay();
        $to = CarbonImmutable::parse($to->format('Y-m-d'), config('app.timezone'))->startOfDay();
        $end = $to->addDay();

        $resources = Resource::query()
            ->occupancyByPeriod($from, $end)
            ->whereIn('space_id', self::spacesFor($user)->select('id'))
            ->when($spaceId !== null, fn ($query) => $query->forSpace((int) $spaceId))
            ->orderBy('space_id')
            ->orderBy('name')
            ->get();

        $rows = $resources->map(fn (Resource $resource) => [
            'resource' => $resource,
            'occupancy' => $resource->occupancy ?? new ResourceOccupancy(0.0, 0.0),
        ]);

        $spaces = $rows
            ->groupBy(fn (array $row) => $row['resource']->space_id)
            ->map(fn (Collection $group, int $id) => [
                'id' => $id,
                'space' => $group->first()['resource']->space->name,
                'rows' => $group->values()->all(),
                'booked' => (float) $group->sum(fn (array $row) => $row['occupancy']->bookedHours),
                'available' => (float) $group->sum(fn (array $row) => $row['occupancy']->availableHours),
            ])
            ->values();

        return new self(
            from: $from,
            to: $to,
            spaces: $spaces->all(),
            bookedHours: (float) $spaces->sum('booked'),
            availableHours: (float) $spaces->sum('available'),
            bookings: $resources->flatMap(fn (Resource $resource) => $resource->slots->pluck('booking_id'))->unique()->count(),
            top: $rows
                ->filter(fn (array $row) => $row['occupancy']->bookedHours > 0)
                ->sortByDesc(fn (array $row) => $row['occupancy']->percentage())
                ->take(5)
                ->values()
                ->all(),
            days: self::days($resources, $from, $end),
        );
    }

    /**
     * Espacios cuyo informe puede sacar $user: el administrador y el contable, todos; el
     * responsable, solo los suyos. Quién puede sacar informes lo decide el permiso reports.view.
     *
     * @return Builder<Space>
     */
    public static function spacesFor(User $user): Builder
    {
        return $user->hasAnyRole([RoleName::Admin, RoleName::Accountant])
            ? Space::query()
            : Space::query()->where('manager_id', $user->id);
    }

    public function percentage(): float
    {
        return self::percentageOf($this->bookedHours, $this->availableHours);
    }

    public static function percentageOf(float $booked, float $available): float
    {
        return $available <= 0 ? 0.0 : round($booked / $available * 100, 2);
    }

    /**
     * Horas reservadas y disponibles de cada día del periodo, sumando todos los recursos. Cada
     * franja cuenta solo por la parte que cae en ese día; las disponibles salen del mismo cálculo
     * que ResourceOccupancy, día a día.
     *
     * @param  Collection<int, \App\Models\Resource>  $resources
     * @return array<int, array<string, mixed>>
     */
    private static function days(Collection $resources, CarbonImmutable $from, CarbonImmutable $end): array
    {
        $days = [];

        for ($day = $from; $day->lessThan($end); $day = $day->addDay()) {
            $next = $day->addDay();
            $booked = 0.0;
            $available = 0.0;

            foreach ($resources as $resource) {
                $available += ResourceOccupancy::of($resource, $day, $next)->availableHours;

                foreach ($resource->slots as $slot) {
                    $booked += self::hoursInside($slot, $day, $next);
                }
            }

            $days[] = ['day' => $day, 'booked' => $booked, 'available' => $available];
        }

        return $days;
    }

    private static function hoursInside(BookingResource $slot, CarbonInterface $from, CarbonInterface $to): float
    {
        $start = $slot->start_at->max($from);
        $end = $slot->end_at->min($to);

        return $end->greaterThan($start) ? $start->diffInSeconds($end) / 3600 : 0.0;
    }
}
