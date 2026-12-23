<?php

namespace App\Models;

use App\Enums\IncidentStatus;
use App\Services\Incidents\IncidentAttachments;
use Database\Factories\IncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $resource_id
 * @property int|null $booking_id
 * @property string $title
 * @property string $description
 * @property IncidentStatus $status
 * @property list<array{file: string, name: string, size: int, mime: string}>|null $attachments
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'resource_id', 'booking_id', 'title', 'description', 'status', 'attachments', 'resolved_at'])]
class Incident extends Model
{
    /** @use HasFactory<IncidentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Los adjuntos (A8) no son una tabla: al borrar la incidencia hay que borrar también sus archivos.
        static::deleted(fn (Incident $incident) => IncidentAttachments::removeAll($incident));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IncidentStatus::class,
            'attachments' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<\App\Models\Resource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
