<?php

namespace App\Services\Incidents;

use App\Models\Incident;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Archivos adjuntos de las incidencias (A8). Se guardan en el disco privado, en una carpeta por
 * incidencia y con un nombre aleatorio; el nombre original solo se usa para mostrarlo y descargarlo.
 * La columna incidents.attachments guarda la lista.
 */
class IncidentAttachments
{
    public const DISK = 'local';

    public const MAX_FILES = 5;

    public const MAX_KILOBYTES = 5120;

    /** Sin SVG ni HTML: pueden llevar scripts. */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /**
     * @param  array<UploadedFile>  $files
     */
    public static function add(Incident $incident, array $files): void
    {
        $attachments = $incident->attachments ?? [];

        foreach ($files as $file) {
            $name = Str::limit($file->getClientOriginalName(), 200, '');
            $size = (int) $file->getSize();
            $mime = (string) $file->getMimeType();
            $path = $file->store(self::directory($incident), self::DISK);

            if ($path === false) {
                throw new RuntimeException("No se ha podido guardar el adjunto {$name}.");
            }

            $attachments[] = ['file' => basename($path), 'name' => $name, 'size' => $size, 'mime' => $mime];
        }

        $incident->update(['attachments' => $attachments]);
    }

    /**
     * Quita un adjunto de la lista y borra el archivo.
     */
    public static function remove(Incident $incident, string $file): void
    {
        if (self::find($incident, $file) === null) {
            return;
        }

        $incident->update([
            'attachments' => array_values(array_filter($incident->attachments ?? [], fn (array $attachment) => $attachment['file'] !== $file)),
        ]);

        Storage::disk(self::DISK)->delete(self::path($incident, $file));
    }

    public static function removeAll(Incident $incident): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::directory($incident));
    }

    /**
     * Se busca en la lista de la incidencia: un nombre que llega en la URL nunca se usa como ruta.
     *
     * @return array{file: string, name: string, size: int, mime: string}|null
     */
    public static function find(Incident $incident, string $file): ?array
    {
        foreach ($incident->attachments ?? [] as $attachment) {
            if ($attachment['file'] === $file) {
                return $attachment;
            }
        }

        return null;
    }

    public static function path(Incident $incident, string $file): string
    {
        return self::directory($incident).'/'.$file;
    }

    private static function directory(Incident $incident): string
    {
        return "incidents/{$incident->id}";
    }
}
