{{-- Gestión de reservas (Livewire): listado con filtros, alta, cambio de horario, cancelación y borrado. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Gestión de reservas') }}</h1>

        @if ($canCreate && ! $showForm)
            <button type="button" wire:click="create" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nueva reserva') }}</button>
        @endif
    </div>

    @if ($notice)
        <p role="status" class="text-sm text-green-700">{{ $notice }}</p>
    @endif

    @if ($problem)
        <p role="alert" class="text-sm text-red-700">{{ $problem }}</p>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="flex flex-col gap-4 rounded-md border border-gray-200 bg-white p-4">
            <h2 class="text-lg font-semibold">{{ $editingId === null ? __('Nueva reserva') : __('Cambiar la reserva n.º :id', ['id' => $editingId]) }}</h2>

            @if ($editingId === null)
                <div class="sm:max-w-xl">
                    <x-form.select name="userId" :label="__('Para quién')" :options="$users" :placeholder="__('Elige un usuario')" wire:model="userId" required />
                </div>
            @endif

            @foreach ($lines as $index => $line)
                <fieldset wire:key="line-{{ $index }}" class="grid items-start gap-4 border-t border-gray-200 pt-4 sm:grid-cols-5">
                    <legend class="sr-only">{{ __('Franja :number', ['number' => $index + 1]) }}</legend>

                    <div class="sm:col-span-2">
                        <x-form.select name="lines.{{ $index }}.resourceId" :label="__('Recurso')" :options="$resources" :placeholder="__('Elige un recurso')" wire:model.live="lines.{{ $index }}.resourceId" required />
                    </div>
                    <x-form.date name="lines.{{ $index }}.day" :label="__('Día')" min="{{ today()->toDateString() }}" wire:model.blur="lines.{{ $index }}.day" required />
                    <x-form.input name="lines.{{ $index }}.start" type="time" step="1800" :label="__('Inicio')" wire:model.blur="lines.{{ $index }}.start" required />
                    <x-form.input name="lines.{{ $index }}.end" type="time" step="1800" :label="__('Fin')" wire:model.blur="lines.{{ $index }}.end" required />

                    @if (count($lines) > 1)
                        <button type="button" wire:click="removeLine({{ $index }})" class="cursor-pointer text-left text-sm text-red-700 underline sm:col-span-5">{{ __('Quitar esta franja') }}</button>
                    @endif
                </fieldset>
            @endforeach

            @error('lines')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror

            @if (count($lines) < \App\Livewire\ManageBookings::MAX_LINES)
                <button type="button" wire:click="addLine" class="cursor-pointer self-start text-sm underline">{{ __('Añadir otro recurso o franja') }}</button>
            @endif

            @if ($this->price !== null)
                <p class="text-sm">
                    <strong>{{ __('Total') }}: {{ number_format((float) $this->price, 2, ',', '.') }} €</strong>
                    <span class="text-gray-600">{{ __('(orientativo: el precio final lo calcula el sistema al reservar)') }}</span>
                </p>
            @endif

            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? __('Crear reserva') : __('Guardar cambios') }}</span>
                    <span wire:loading wire:target="save">{{ __('Guardando…') }}</span>
                </button>
                <button type="button" wire:click="closeForm" class="cursor-pointer text-sm underline">{{ __('Cerrar') }}</button>
            </div>
        </form>
    @endif

    <div class="flex flex-wrap items-end gap-4">
        <x-form.input name="search" type="search" :label="__('Buscar por nombre o correo')" wire:model.live.debounce.300ms="search" />
        <x-form.date name="dayFilter" :label="__('Día')" wire:model.live="dayFilter" />
        <x-form.select name="statusFilter" :label="__('Estado')" :options="$statuses" :placeholder="__('Todos')" wire:model.live="statusFilter" />
        <div class="py-2">
            <x-form.checkbox name="upcoming" :label="__('Solo de hoy en adelante')" wire:model.live="upcoming" />
        </div>
        <p wire:loading.delay wire:target="search, dayFilter, statusFilter, upcoming, gotoPage, nextPage, previousPage" role="status" class="py-2 text-sm text-gray-600">{{ __('Cargando…') }}</p>
    </div>

    @if ($this->bookings->isEmpty())
        <p class="text-gray-700">{{ __('No hay reservas que mostrar.') }}</p>
    @else
        <table class="w-full bg-white text-left text-sm">
            <thead class="border-b border-gray-200">
                <tr>
                    <th class="p-3 font-medium">{{ __('N.º') }}</th>
                    <th class="p-3 font-medium">{{ __('Fecha') }}</th>
                    <th class="p-3 font-medium">{{ __('Usuario') }}</th>
                    <th class="p-3 font-medium">{{ __('Recursos') }}</th>
                    <th class="p-3 font-medium">{{ __('Estado') }}</th>
                    <th class="p-3 font-medium">{{ __('Total') }}</th>
                    <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->bookings as $booking)
                    @php($isCancellable = in_array($booking->id, $this->cancellableIds, true))
                    <tr wire:key="booking-{{ $booking->id }}" class="border-b border-gray-100 align-top">
                        <td class="p-3">{{ $booking->id }}</td>
                        <td class="p-3">{{ $booking->date->format('d/m/Y') }}</td>
                        <td class="p-3">
                            {{ $booking->user?->name ?? '—' }}
                            @if ($booking->user?->trashed())
                                <span class="text-gray-500">({{ __('dado de baja') }})</span>
                            @endif
                        </td>
                        <td class="p-3">
                            @foreach ($booking->resources as $resource)
                                <div>{{ $resource->space->name }} · {{ $resource->name }}, {{ $resource->pivot->start_at->format('H:i') }}–{{ $resource->pivot->end_at->format('H:i') }}</div>
                            @endforeach
                        </td>
                        <td class="p-3">{{ $booking->status->label() }}</td>
                        <td class="p-3">{{ number_format((float) $booking->total, 2, ',', '.') }} €</td>
                        <td class="p-3">
                            <div class="flex flex-wrap gap-3">
                                <a href="{{ route('my-bookings.show', $booking) }}" class="underline">{{ __('Ver detalle') }}</a>
                                @if ($isCancellable && $booking->invoice_id === null)
                                    @can('update', $booking)
                                        <button type="button" wire:click="edit({{ $booking->id }})" class="cursor-pointer underline">{{ __('Cambiar') }}</button>
                                    @endcan
                                @endif
                                @if ($isCancellable)
                                    @can('cancel', $booking)
                                        <button
                                            type="button"
                                            wire:click="cancel({{ $booking->id }})"
                                            wire:confirm="{{ __('¿Cancelar la reserva n.º :id? Sus franjas quedarán libres.', ['id' => $booking->id]) }}"
                                            class="cursor-pointer text-red-700 underline"
                                        >{{ __('Cancelar reserva') }}</button>
                                    @endcan
                                @endif
                                @if ($booking->invoice_id === null && in_array($booking->status, [\App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::Expired], true))
                                    @can('delete', $booking)
                                        <button
                                            type="button"
                                            wire:click="delete({{ $booking->id }})"
                                            wire:confirm="{{ __('¿Borrar la reserva n.º :id del listado?', ['id' => $booking->id]) }}"
                                            class="cursor-pointer text-red-700 underline"
                                        >{{ __('Borrar') }}</button>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $this->bookings->links() }}
    @endif
</div>
