<?php

namespace App\Imports;

use App\Enums\ResourceType;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * A1 (sprint 6): alta y actualización de recursos desde una hoja de cálculo (xlsx o csv) con las
 * columnas de ResourcesExport. Un recurso se identifica por su espacio y su nombre (sin distinguir
 * mayúsculas, como UniqueResourceName): si ya existe se actualiza; si no, se crea.
 *
 * Todo o nada: primero se validan todas las filas y, si alguna falla, no se guarda ninguna y se
 * devuelven los errores con su número de fila. Si todas son válidas, se guardan en una transacción.
 */
class ResourcesImport implements SkipsEmptyRows, ToCollection, WithHeadingRow
{
    /** Filas como máximo por archivo. */
    public const MAX_ROWS = 500;

    /** @var list<string> Errores para mostrar, ya con "Fila N: …". */
    public array $errors = [];

    public int $created = 0;

    public int $updated = 0;

    /** Filas de recursos que ya existían con los mismos datos. */
    public int $unchanged = 0;

    public function __construct(private User $user) {}

    /**
     * @param  Collection<int, mixed>  $collection
     */
    public function collection(Collection $collection): void
    {
        if ($collection->isEmpty()) {
            $this->errors[] = __('El archivo no tiene filas.');

            return;
        }

        if ($collection->count() > self::MAX_ROWS) {
            $this->errors[] = __('El archivo no puede tener más de :max filas.', ['max' => self::MAX_ROWS]);

            return;
        }

        // Nombre → id de los espacios que gestiona el usuario: solo puede importar en ellos.
        /** @var array<string, int> $spaces */
        $spaces = $this->user->manageableSpaces()->pluck('id', 'name')->all();

        $rows = [];
        $seen = [];

        foreach ($collection->values() as $index => $row) {
            // La fila 1 es la cabecera: la primera de datos es la 2.
            $number = $index + 2;
            $data = $this->normalize($row instanceof Collection ? $row->all() : (array) $row);
            $validator = Validator::make($data, $this->rules(array_keys($spaces)), $this->messages());

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $this->errors[] = __('Fila :row: :message', ['row' => $number, 'message' => $message]);
                }

                continue;
            }

            $space = (string) $data['espacio'];
            $key = $space.'|'.mb_strtolower((string) $data['nombre']);

            if (isset($seen[$key])) {
                $this->errors[] = __('Fila :row: :message', ['row' => $number, 'message' => __('El recurso ya aparece en la fila :first.', ['first' => $seen[$key]])]);

                continue;
            }

            $seen[$key] = $number;
            $rows[$number] = [...$data, 'space_id' => $spaces[$space]];
        }

        if ($this->errors !== []) {
            return;
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $this->save($row);
            }
        });
    }

    /**
     * Reglas de una fila: las mismas que el formulario de recursos (StoreResourceRequest), con el
     * espacio por su nombre.
     *
     * @param  list<string>  $spaceNames
     * @return array<string, array<int, mixed>>
     */
    public function rules(array $spaceNames): array
    {
        return [
            'espacio' => ['required', 'string', Rule::in($spaceNames)],
            'nombre' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::enum(ResourceType::class)],
            'capacidad' => ['required', 'integer', 'min:0', 'max:65535'],
            'tarifa_por_hora' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'espacio.required' => __('El espacio es obligatorio.'),
            'espacio.string' => __('El espacio no es válido.'),
            'espacio.in' => __('El espacio no existe o no lo gestionas.'),
            'nombre.required' => __('El nombre es obligatorio.'),
            'nombre.string' => __('El nombre no es válido.'),
            'nombre.max' => __('El nombre no puede superar los :max caracteres.'),
            'tipo.required' => __('El tipo es obligatorio.'),
            'tipo.enum' => __('El tipo no es válido.'),
            'capacidad.required' => __('La capacidad es obligatoria.'),
            'capacidad.integer' => __('La capacidad debe ser un número entero.'),
            'capacidad.min' => __('La capacidad no puede ser negativa.'),
            'capacidad.max' => __('La capacidad no puede superar :max.'),
            'tarifa_por_hora.required' => __('La tarifa por hora es obligatoria.'),
            'tarifa_por_hora.numeric' => __('La tarifa por hora debe ser un número.'),
            'tarifa_por_hora.decimal' => __('La tarifa por hora admite como máximo dos decimales.'),
            'tarifa_por_hora.min' => __('La tarifa por hora no puede ser negativa.'),
            'tarifa_por_hora.max' => __('La tarifa por hora no puede superar :max.'),
            'activo.boolean' => __('El valor de "activo" debe ser 1 o 0.'),
        ];
    }

    /**
     * Solo las columnas conocidas. Los textos, recortados; un nombre o espacio numérico ("101") se
     * trata como texto; las celdas vacías, como null.
     *
     * @param  array<mixed>  $row
     * @return array<string, mixed>
     */
    private function normalize(array $row): array
    {
        $data = [];

        foreach (['espacio', 'nombre', 'tipo', 'capacidad', 'tarifa_por_hora', 'activo'] as $column) {
            $value = $row[$column] ?? null;

            if (is_string($value)) {
                $value = trim($value);
            } elseif (in_array($column, ['espacio', 'nombre', 'tipo'], true) && (is_int($value) || is_float($value))) {
                $value = (string) $value;
            }

            $data[$column] = $value === '' ? null : $value;
        }

        return $data;
    }

    /**
     * Crea o actualiza el recurso de una fila ya validada.
     *
     * @param  array<string, mixed>  $row
     */
    private function save(array $row): void
    {
        $attributes = [
            'type' => $row['tipo'],
            'capacity' => (int) $row['capacidad'],
            'hourly_rate' => $row['tarifa_por_hora'],
        ];

        if ($row['activo'] !== null) {
            $attributes['active'] = filter_var($row['activo'], FILTER_VALIDATE_BOOLEAN);
        }

        $resource = Resource::query()
            ->where('space_id', $row['space_id'])
            ->whereRaw('LOWER(name) = LOWER(?)', [$row['nombre']])
            ->first();

        if ($resource === null) {
            Resource::create([...$attributes, 'space_id' => $row['space_id'], 'name' => $row['nombre']]);
            $this->created++;

            return;
        }

        $resource->fill($attributes);

        if (! $resource->isDirty()) {
            $this->unchanged++;

            return;
        }

        $resource->save();
        $this->updated++;
    }
}
