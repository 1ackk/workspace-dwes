{{-- Gestión de recursos (Livewire): listado con filtros, alta, edición y borrado sin salir de la página. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Recursos') }}</h1>

        <div class="flex items-center gap-3">
            <a href="{{ route('manager.resources.export') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-100">{{ __('Exportar a Excel') }}</a>
            @can('create', \App\Models\Resource::class)
                @unless ($showForm)
                    <button type="button" wire:click="create" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nuevo recurso') }}</button>
                @endunless
            @endcan
        </div>
    </div>

    {{-- Mensaje de la importación, que es un formulario normal con redirección. --}}
    @session('status')
        <p role="status" class="text-sm text-green-700">{{ $value }}</p>
    @endsession

    @if ($notice)
        <p role="status" class="text-sm text-green-700">{{ $notice }}</p>
    @endif

    @if ($problem)
        <p role="alert" class="text-sm text-red-700">{{ $problem }}</p>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="flex flex-col gap-4 rounded-md border border-gray-200 bg-white p-4 sm:max-w-xl">
            <h2 class="text-lg font-semibold">{{ $editingId === null ? __('Nuevo recurso') : __('Editar recurso') }}</h2>

            <x-form.select name="spaceId" :label="__('Espacio')" :options="$spaces" wire:model.live="spaceId" required />
            <x-form.input name="name" :label="__('Nombre')" wire:model.blur="name" required />
            <x-form.select name="type" :label="__('Tipo')" :options="$types" wire:model="type" required />
            <x-form.textarea name="description" :label="__('Descripción')" wire:model.blur="description" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input name="capacity" type="number" min="0" :label="__('Capacidad')" wire:model.blur="capacity" required />
                <x-form.input name="hourlyRate" type="number" min="0" step="0.01" :label="__('Tarifa por hora')" wire:model.blur="hourlyRate" required />
            </div>

            <x-form.checkbox name="active" :label="__('Activo (se puede reservar)')" wire:model="active" />

            <p class="text-sm text-gray-600">{{ __('Cambiar la tarifa no altera las reservas que ya existen: cada una guarda su precio.') }}</p>

            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? __('Crear recurso') : __('Guardar cambios') }}</span>
                    <span wire:loading wire:target="save">{{ __('Guardando…') }}</span>
                </button>
                <button type="button" wire:click="closeForm" class="cursor-pointer text-sm underline">{{ __('Cancelar') }}</button>
            </div>
        </form>
    @endif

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

    <div class="flex flex-wrap items-end gap-4">
        <x-form.input name="search" type="search" :label="__('Buscar por nombre')" wire:model.live.debounce.300ms="search" />
        <x-form.select name="spaceFilter" :label="__('Espacio')" :options="$spaces" :placeholder="__('Todos')" wire:model.live="spaceFilter" />
        <p wire:loading.delay wire:target="search, spaceFilter, gotoPage, nextPage, previousPage" role="status" class="py-2 text-sm text-gray-600">{{ __('Cargando…') }}</p>
    </div>

    @if ($this->resources->isEmpty())
        <p class="text-gray-700">{{ __('No hay recursos que mostrar.') }}</p>
    @else
        <table class="w-full bg-white text-left text-sm">
            <thead class="border-b border-gray-200">
                <tr>
                    <th class="p-3 font-medium">{{ __('Espacio') }}</th>
                    <th class="p-3 font-medium">{{ __('Nombre') }}</th>
                    <th class="p-3 font-medium">{{ __('Tipo') }}</th>
                    <th class="p-3 font-medium">{{ __('Capacidad') }}</th>
                    <th class="p-3 font-medium">{{ __('Tarifa por hora') }}</th>
                    <th class="p-3 font-medium">{{ __('Estado') }}</th>
                    <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->resources as $resource)
                    <tr wire:key="resource-{{ $resource->id }}" class="border-b border-gray-100">
                        <td class="p-3">{{ $resource->space->name }}</td>
                        <td class="p-3">{{ $resource->name }}</td>
                        <td class="p-3">{{ $resource->type->label() }}</td>
                        <td class="p-3">{{ $resource->capacity }}</td>
                        <td class="p-3">{{ number_format((float) $resource->hourly_rate, 2, ',', '.') }} €</td>
                        <td class="p-3">{{ $resource->active ? __('Activo') : __('Inactivo') }}</td>
                        <td class="flex gap-3 p-3">
                            @can('update', $resource)
                                <button type="button" wire:click="edit({{ $resource->id }})" class="cursor-pointer underline">{{ __('Editar') }}</button>
                            @endcan
                            @can('delete', $resource)
                                <button
                                    type="button"
                                    wire:click="delete({{ $resource->id }})"
                                    wire:confirm="{{ __('¿Seguro que quieres borrar «:name»? No se puede deshacer.', ['name' => $resource->name]) }}"
                                    class="cursor-pointer text-red-700 underline"
                                >{{ __('Borrar') }}</button>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $this->resources->links() }}
    @endif
</div>
