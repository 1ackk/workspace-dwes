<?php

namespace App\Http\Requests\Manager;

use App\Models\Resource;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A1 (sprint 6): el archivo de la importación de recursos. Las filas las valida ResourcesImport.
 */
class ImportResourcesRequest extends FormRequest
{
    /** Tamaño máximo del archivo, en kilobytes. */
    public const MAX_KILOBYTES = 2048;

    public function authorize(): bool
    {
        return $this->user()->can('create', Resource::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:'.self::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Elige el archivo que quieres importar.'),
            'file.file' => __('El archivo no se ha subido bien. Inténtalo de nuevo.'),
            'file.extensions' => __('El archivo debe ser una hoja de cálculo xlsx o csv.'),
            'file.max' => __('El archivo no puede pesar más de :max KB.'),
        ];
    }
}
