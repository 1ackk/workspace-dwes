<x-layouts::app :title="__('Recursos')">
    <div class="flex flex-col gap-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold">{{ __('Recursos') }}</h1>

            <div class="flex items-center gap-3">
                <a href="{{ route('manager.resources.export') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-100">{{ __('Exportar a Excel') }}</a>
                <a href="{{ route('manager.resources.create') }}" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nuevo recurso') }}</a>
            </div>
        </div>

        @session('status')
            <p class="text-sm text-green-700">{{ $value }}</p>
        @endsession

        {{-- A1: importar recursos desde una hoja de cálculo con las columnas de la exportación. --}}
        <section class="flex flex-col gap-3 rounded-md border border-gray-200 bg-white p-4" aria-labelledby="import-title">
            <h2 id="import-title" class="font-semibold">{{ __('Importar desde Excel') }}</h2>
            <p class="text-sm text-gray-700">{{ __('Sube un archivo xlsx o csv con las columnas espacio, nombre, tipo, capacidad, tarifa_por_hora y activo, como el que se descarga con "Exportar a Excel". Los recursos que ya existen en ese espacio con el mismo nombre se actualizan; el resto se crean. Si alguna fila tiene errores no se importa nada.') }}</p>

            <form method="POST" action="{{ route('manager.resources.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                @csrf
                <label for="file" class="sr-only">{{ __('Archivo') }}</label>
                <input id="file" name="file" type="file" accept=".xlsx,.csv" required class="text-sm"
                    @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
                <button type="submit" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Importar') }}</button>
            </form>

            @error('file')
                <p id="file-error" class="text-sm text-red-700">{{ $message }}</p>
            @enderror

            @session('import_errors')
                <div class="text-sm text-red-700" role="alert">
                    <p class="font-medium">{{ __('No se ha importado nada. Corrige estos errores y vuelve a subir el archivo:') }}</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($value as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endsession
        </section>

        @if ($resources->isEmpty())
            <p class="text-gray-700">{{ __('Todavía no hay recursos.') }}</p>
        @else
            <table class="w-full bg-white text-left text-sm">
                <thead class="border-b border-gray-200">
                    <tr>
                        <th class="p-3 font-medium">{{ __('Espacio') }}</th>
                        <th class="p-3 font-medium">{{ __('Nombre') }}</th>
                        <th class="p-3 font-medium">{{ __('Tipo') }}</th>
                        <th class="p-3 font-medium">{{ __('Capacidad') }}</th>
                        <th class="p-3 font-medium">{{ __('Tarifa por hora') }}</th>
                        <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($resources as $resource)
                        <tr class="border-b border-gray-100">
                            <td class="p-3">{{ $resource->space->name }}</td>
                            <td class="p-3">{{ $resource->name }}</td>
                            <td class="p-3">{{ $resource->type->label() }}</td>
                            <td class="p-3">{{ $resource->capacity }}</td>
                            <td class="p-3">{{ number_format((float) $resource->hourly_rate, 2, ',', '.') }} €</td>
                            <td class="p-3">
                                <a href="{{ route('manager.resources.edit', $resource) }}" class="underline">{{ __('Editar') }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{ $resources->links() }}
        @endif
    </div>
</x-layouts::app>
