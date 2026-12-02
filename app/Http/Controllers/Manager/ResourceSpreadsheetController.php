<?php

namespace App\Http\Controllers\Manager;

use App\Exports\ResourcesExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\ImportResourcesRequest;
use App\Imports\ResourcesImport;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Exceptions\LaravelExcelException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A1 (sprint 6): exportar e importar los recursos con una hoja de cálculo (Laravel Excel). Quién
 * entra lo decide el grupo de rutas (responsable y administrador) y la ResourcePolicy; de qué
 * espacios, User::manageableSpaces(), igual que el listado.
 */
class ResourceSpreadsheetController extends Controller
{
    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('viewAny', Resource::class);

        /** @var User $user */
        $user = $request->user();

        return Excel::download(new ResourcesExport($user), 'recursos-'.now()->format('Y-m-d').'.xlsx');
    }

    public function import(ImportResourcesRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $import = new ResourcesImport($user);

        /** @var UploadedFile $file La regla "file" ya garantiza que es un único archivo subido. */
        $file = $request->file('file');

        try {
            Excel::import($import, $file);
        } catch (LaravelExcelException|SpreadsheetException) {
            return back()->with('import_errors', [__('No se ha podido leer el archivo. Comprueba que es una hoja de cálculo xlsx o csv.')]);
        }

        if ($import->errors !== []) {
            return back()->with('import_errors', $import->errors);
        }

        return to_route('manager.resources.index')->with('status', __('Importación terminada: :created recursos nuevos, :updated actualizados y :unchanged sin cambios.', [
            'created' => $import->created,
            'updated' => $import->updated,
            'unchanged' => $import->unchanged,
        ]));
    }
}
