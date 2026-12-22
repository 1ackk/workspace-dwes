{{-- Incidencias (Livewire): listado, alta, gestión y borrado sin salir de la página. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Incidencias') }}</h1>

        @can('create', \App\Models\Incident::class)
            @unless ($showForm)
                <button type="button" wire:click="create" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nueva incidencia') }}</button>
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
            <h2 class="text-lg font-semibold">{{ $editingId === null ? __('Nueva incidencia') : __('Gestionar incidencia') }}</h2>

            @if ($editingId === null)
                <x-form.select name="resourceId" :label="__('Recurso afectado')" :options="$resources" :placeholder="__('Elige un recurso')" wire:model="resourceId" />
            @endif

            <x-form.input name="title" :label="__('Título')" wire:model.blur="title" required />

            <x-form.editor name="description" :label="__('Qué ha pasado')" wire:key="description-{{ $editingId ?? 'new' }}" />

            <x-form.dropzone name="uploads" :label="__('Adjuntos')" :hint="__('Hasta :max archivos JPG, PNG, WebP o PDF, de 5 MB como mucho.', ['max' => \App\Services\Incidents\IncidentAttachments::MAX_FILES])" accept=".jpg,.jpeg,.png,.webp,.pdf" wire:model="uploads" />

            @if ($attachments !== [] || $uploads !== [])
                <ul class="flex flex-col gap-1 text-sm" aria-label="{{ __('Archivos de la incidencia') }}">
                    @foreach ($attachments as $attachment)
                        <li wire:key="attachment-{{ $attachment['file'] }}" class="flex items-center justify-between gap-3">
                            <a href="{{ route('incidents.attachment', [$editingId, $attachment['file']]) }}" target="_blank" class="truncate underline">{{ $attachment['name'] }}</a>
                            <button type="button" wire:click="removeAttachment('{{ $attachment['file'] }}')" wire:confirm="{{ __('¿Seguro que quieres quitar «:name»? No se puede deshacer.', ['name' => $attachment['name']]) }}" class="cursor-pointer text-red-700 underline">{{ __('Quitar') }}</button>
                        </li>
                    @endforeach
                    @foreach ($uploads as $upload)
                        <li wire:key="upload-{{ $upload->getFilename() }}" class="flex items-center justify-between gap-3">
                            <span class="truncate">{{ $upload->getClientOriginalName() }} <span class="text-gray-600">{{ __('(se guardará con la incidencia)') }}</span></span>
                            <button type="button" wire:click="$removeUpload('uploads', '{{ $upload->getFilename() }}')" class="cursor-pointer text-red-700 underline">{{ __('Quitar') }}</button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($editingId !== null)
                <x-form.select name="status" :label="__('Estado')" :options="$nextStatuses" :placeholder="false" wire:model="status" />
            @endif

            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? __('Abrir incidencia') : __('Guardar cambios') }}</span>
                    <span wire:loading wire:target="save">{{ __('Guardando…') }}</span>
                </button>
                <button type="button" wire:click="closeForm" class="cursor-pointer text-sm underline">{{ __('Cancelar') }}</button>
            </div>
        </form>
    @endif

    <div class="flex flex-wrap items-end gap-4">
        <x-form.select name="statusFilter" :label="__('Estado')" :options="$statuses" :value="$statusFilter" :placeholder="__('Todos')" wire:model.live="statusFilter" />
        <p wire:loading.delay wire:target="statusFilter, gotoPage, nextPage, previousPage" role="status" class="py-2 text-sm text-gray-600">{{ __('Cargando…') }}</p>
    </div>

    @if ($this->incidents->isEmpty())
        <p class="text-gray-700">{{ __('No hay incidencias que mostrar.') }}</p>
    @else
        <table class="w-full bg-white text-left text-sm">
            <thead class="border-b border-gray-200">
                <tr>
                    <th class="p-3 font-medium">{{ __('Título') }}</th>
                    <th class="p-3 font-medium">{{ __('Recurso') }}</th>
                    <th class="p-3 font-medium">{{ __('Abierta por') }}</th>
                    <th class="p-3 font-medium">{{ __('Estado') }}</th>
                    <th class="p-3 font-medium">{{ __('Fecha') }}</th>
                    <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->incidents as $incident)
                    <tr wire:key="incident-{{ $incident->id }}" class="border-b border-gray-100">
                        <td class="p-3">
                            <a href="{{ route('incidents.show', $incident) }}" class="underline">{{ $incident->title }}</a>
                        </td>
                        <td class="p-3">{{ $incident->resource->space->name }} · {{ $incident->resource->name }}</td>
                        <td class="p-3">{{ $incident->user?->name ?? '—' }}</td>
                        <td class="p-3">{{ $incident->status->label() }}</td>
                        <td class="p-3">{{ $incident->created_at?->format('d/m/Y') }}</td>
                        <td class="flex gap-3 p-3">
                            @can('update', $incident)
                                <button type="button" wire:click="edit({{ $incident->id }})" class="cursor-pointer underline">{{ __('Gestionar') }}</button>
                            @endcan
                            @can('delete', $incident)
                                {{-- El autor solo puede retirarla mientras sigue abierta; el administrador, siempre. --}}
                                @if (auth()->user()->can('incidents.delete') || $incident->status === \App\Enums\IncidentStatus::Open)
                                    <button
                                        type="button"
                                        wire:click="delete({{ $incident->id }})"
                                        wire:confirm="{{ __('¿Seguro que quieres borrar «:title»? No se puede deshacer.', ['title' => $incident->title]) }}"
                                        class="cursor-pointer text-red-700 underline"
                                    >{{ auth()->user()->can('incidents.delete') ? __('Borrar') : __('Retirar') }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $this->incidents->links() }}
    @endif
</div>
