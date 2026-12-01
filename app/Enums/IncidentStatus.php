<?php

namespace App\Enums;

enum IncidentStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Abierta'),
            self::InProgress => __('En curso'),
            self::Resolved => __('Resuelta'),
            self::Closed => __('Cerrada'),
        };
    }

    /**
     * Estados a los que se puede pasar desde este. Cerrada es el final: no se reabre.
     * Resuelta puede volver a "En curso" si el problema reaparece.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Open => [self::InProgress, self::Resolved, self::Closed],
            self::InProgress => [self::Open, self::Resolved, self::Closed],
            self::Resolved => [self::InProgress, self::Closed],
            self::Closed => [],
        };
    }

    public function canMoveTo(self $status): bool
    {
        return $status === $this || in_array($status, $this->nextStatuses(), true);
    }
}
