<?php

namespace App\Exports;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * A1 (sprint 6): los recursos de los espacios que gestiona el usuario, en una hoja de cálculo. Las
 * columnas son las mismas que lee ResourcesImport, así que el archivo exportado se puede editar y
 * volver a importar.
 */
class ResourcesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * Cabeceras fijas (no se traducen): son las claves que lee la importación.
     */
    public const COLUMNS = ['espacio', 'nombre', 'tipo', 'capacidad', 'tarifa_por_hora', 'activo'];

    public function __construct(private User $user) {}

    /**
     * Las mismas reglas que el listado de recursos: el administrador, todos; el responsable, los de
     * sus espacios.
     *
     * @return Builder<\App\Models\Resource>
     */
    public function query(): Builder
    {
        return Resource::query()
            ->with('space')
            ->whereIn('space_id', $this->user->manageableSpaces()->select('id'))
            ->orderBy('space_id')
            ->orderBy('name');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return self::COLUMNS;
    }

    /**
     * El tipo va por su valor (room, desk…), que no cambia con el idioma; activo, como 1 o 0.
     *
     * @return list<int|float|string>
     */
    public function map(mixed $row): array
    {
        if (! $row instanceof Resource) {
            throw new InvalidArgumentException('ResourcesExport solo exporta recursos.');
        }

        return [
            $row->space->name,
            $row->name,
            $row->type->value,
            $row->capacity,
            (float) $row->hourly_rate,
            $row->active ? 1 : 0,
        ];
    }
}
