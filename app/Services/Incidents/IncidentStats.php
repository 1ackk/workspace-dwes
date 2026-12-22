<?php

namespace App\Services\Incidents;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use Illuminate\Support\Collection;

/**
 * Recuento de un grupo de incidencias (todas, las de un espacio o las de un recurso).
 */
readonly class IncidentStats
{
    /**
     * @param  array<string, int>  $byStatus  Cuántas hay en cada estado (valor de IncidentStatus); están los cuatro.
     * @param  float|null  $averageHours  Horas de media entre abrirla y resolverla; null si no se ha resuelto ninguna.
     */
    public function __construct(
        public int $total,
        public array $byStatus,
        public ?float $averageHours,
    ) {}

    /**
     * @param  Collection<int, Incident>  $incidents
     */
    public static function of(Collection $incidents): self
    {
        $byStatus = [];

        foreach (IncidentStatus::cases() as $status) {
            $byStatus[$status->value] = $incidents->where('status', $status)->count();
        }

        $hours = $incidents
            ->map(fn (Incident $incident) => self::resolutionHours($incident))
            ->reject(fn (?float $value) => $value === null);

        return new self(
            total: $incidents->count(),
            byStatus: $byStatus,
            averageHours: $hours->isEmpty() ? null : round((float) $hours->avg(), 1),
        );
    }

    /**
     * Sin resolver: abiertas o en curso.
     */
    public function pending(): int
    {
        return $this->byStatus[IncidentStatus::Open->value] + $this->byStatus[IncidentStatus::InProgress->value];
    }

    /**
     * Una incidencia cerrada sin pasar por "Resuelta" no tiene resolved_at y no cuenta en la media.
     */
    public static function resolutionHours(Incident $incident): ?float
    {
        return $incident->resolved_at === null || $incident->created_at === null
            ? null
            : max(0.0, $incident->created_at->diffInMinutes($incident->resolved_at) / 60);
    }
}
