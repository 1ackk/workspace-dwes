{{-- Gestión de espacios (Livewire): listado, alta, edición y borrado sin salir de la página. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Espacios') }}</h1>

        @can('create', \App\Models\Space::class)
            @unless ($showForm)
                <button type="button" wire:click="create" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nuevo espacio') }}</button>
            @endunless
        @endcan
    </div>

    @if ($notice)
        <p role="status" class="text-sm text-green-700">{{ $notice }}</p>
    @endif

    @if ($problem)
        <p role="alert" class="text-sm text-red-700">{{ $problem }}</p>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="flex flex-col gap-4 rounded-md border border-gray-200 bg-white p-4 sm:max-w-xl">
            <h2 class="text-lg font-semibold">{{ $editingId === null ? __('Nuevo espacio') : __('Editar espacio') }}</h2>

            <x-form.input name="name" :label="__('Nombre')" wire:model.blur="name" required />

            <div class="flex flex-col gap-1">
                <x-form.label for="description" :value="__('Descripción')" />
                <textarea
                    id="description"
                    name="description"
                    rows="3"
                    wire:model.blur="description"
                    @error('description') aria-invalid="true" aria-describedby="description-error" @enderror
                    class="rounded-md border border-gray-300 px-3 py-2 text-sm aria-invalid:border-red-600"
                ></textarea>
                @error('description')
                    <p id="description-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-form.input name="location" :label="__('Ubicación')" wire:model.blur="location" required />
            <x-form.input name="noticeHours" type="number" min="0" :label="__('Antelación mínima para cancelar (horas)')" wire:model.blur="noticeHours" required />

            @if ($editingId === null)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input name="opensAt" type="time" step="1800" :label="__('Abre a las')" wire:model.blur="opensAt" required />
                    <x-form.input name="closesAt" type="time" step="1800" :label="__('Cierra a las')" wire:model.blur="closesAt" required />
                </div>

                <x-form.select name="managerId" :label="__('Responsable')" :options="$managers" :placeholder="__('Elige un responsable')" wire:model="managerId" />
            @else
                <p class="text-sm text-gray-600">{{ __('El horario y el responsable no se cambian aquí: podrían dejar fuera de horario reservas que ya existen.') }}</p>
            @endif

            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? __('Crear espacio') : __('Guardar cambios') }}</span>
                    <span wire:loading wire:target="save">{{ __('Guardando…') }}</span>
                </button>
                <button type="button" wire:click="closeForm" class="cursor-pointer text-sm underline">{{ __('Cancelar') }}</button>
            </div>
        </form>
    @endif

    @if ($this->spaces->isEmpty())
        <p class="text-gray-700">{{ __('No gestionas ningún espacio.') }}</p>
    @else
        <table class="w-full bg-white text-left text-sm">
            <thead class="border-b border-gray-200">
                <tr>
                    <th class="p-3 font-medium">{{ __('Nombre') }}</th>
                    <th class="p-3 font-medium">{{ __('Ubicación') }}</th>
                    <th class="p-3 font-medium">{{ __('Horario') }}</th>
                    <th class="p-3 font-medium">{{ __('Responsable') }}</th>
                    <th class="p-3 font-medium">{{ __('Recursos') }}</th>
                    <th class="p-3 font-medium">{{ __('Antelación de cancelación') }}</th>
                    <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->spaces as $space)
                    <tr wire:key="space-{{ $space->id }}" class="border-b border-gray-100">
                        <td class="p-3">{{ $space->name }}</td>
                        <td class="p-3">{{ $space->location }}</td>
                        <td class="p-3">{{ substr($space->opens_at, 0, 5) }}–{{ substr($space->closes_at, 0, 5) }}</td>
                        <td class="p-3">{{ $space->manager->name }}</td>
                        <td class="p-3">{{ $space->resources_count }}</td>
                        <td class="p-3">{{ $space->cancellation_notice_hours }} h</td>
                        <td class="flex gap-3 p-3">
                            @can('update', $space)
                                <button type="button" wire:click="edit({{ $space->id }})" class="cursor-pointer underline">{{ __('Editar') }}</button>
                            @endcan
                            @can('delete', $space)
                                <button
                                    type="button"
                                    wire:click="delete({{ $space->id }})"
                                    wire:confirm="{{ __('¿Seguro que quieres borrar «:name»? No se puede deshacer.', ['name' => $space->name]) }}"
                                    class="cursor-pointer text-red-700 underline"
                                >{{ __('Borrar') }}</button>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
