<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Services\Incidents\IncidentAttachments;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncidentAttachmentController extends Controller
{
    /**
     * Abre un adjunto (A8). Está en el disco privado: solo se llega por aquí, y lo ve quien puede ver
     * la incidencia (IncidentPolicy::view).
     */
    public function __invoke(Incident $incident, string $file): StreamedResponse
    {
        $incident->load('resource.space');

        Gate::authorize('view', $incident);

        $attachment = IncidentAttachments::find($incident, $file);
        $path = IncidentAttachments::path($incident, $file);

        abort_if($attachment === null || Storage::disk(IncidentAttachments::DISK)->missing($path), 404);

        // nosniff: el navegador respeta el tipo guardado y no lo adivina por el contenido.
        return Storage::disk(IncidentAttachments::DISK)->response($path, $attachment['name'], [
            'Content-Type' => $attachment['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
