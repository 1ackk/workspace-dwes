<?php

namespace App\Services\Summary;

use App\Models\BookingResource;
use App\Services\Incidents\IncidentStats;
use App\Services\Occupancy\OccupancyReport;
use Illuminate\Support\Collection;

/**
 * Las cifras de un espacio (o de todos) en un periodo. Los importes, en céntimos para sumar exacto.
 */
readonly class SpaceFigures
{
    public function __construct(
        public float $bookedHours,
        public float $availableHours,
        public int $bookings,
        public int $revenue,
        public int $invoiced,
        public int $incidents,
        public ?float $resolutionHours,
    ) {}

    /**
     * @param  array<string, mixed>  $hours  booked y available, como los da OccupancyReport.
     * @param  Collection<int, BookingResource>  $slots  Franjas pagadas, con su reserva.
     */
    public static function of(array $hours, Collection $slots, IncidentStats $incidents): self
    {
        return new self(
            bookedHours: $hours['booked'],
            availableHours: $hours['available'],
            bookings: $slots->unique('booking_id')->count(),
            revenue: self::cents($slots),
            invoiced: self::cents($slots->filter(fn (BookingResource $slot) => $slot->booking->invoice_id !== null)),
            incidents: $incidents->total,
            resolutionHours: $incidents->averageHours,
        );
    }

    /**
     * @param  Collection<int, BookingResource>  $slots
     */
    public static function cents(Collection $slots): int
    {
        return (int) $slots->sum(fn (BookingResource $slot) => (int) round((float) $slot->precio_final * 100));
    }

    public function occupancy(): float
    {
        return OccupancyReport::percentageOf($this->bookedHours, $this->availableHours);
    }

    /**
     * Ingresos medios por hora disponible: compara espacios de distinto tamaño.
     */
    public function revenuePerAvailableHour(): float
    {
        return $this->availableHours <= 0 ? 0.0 : round($this->revenue / 100 / $this->availableHours, 2);
    }
}
