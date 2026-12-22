{{-- Mis reservas (Livewire): los filtros se aplican al cambiarlos, sin botón ni recarga. --}}
<div class="flex flex-col gap-6">
    <h1 class="text-2xl font-semibold">{{ __('Mis reservas') }}</h1>

    @if ($notice)
        <p role="status" class="text-sm text-green-700">{{ $notice }}</p>
    @endif

    @if ($problem)
        <p role="alert" class="text-sm text-red-700">{{ $problem }}</p>
    @endif

    <div class="flex flex-wrap items-end gap-4">
        <x-form.date name="from" :label="__('Desde')" :value="$from" wire:model.live="from" />
        <x-form.date name="to" :label="__('Hasta')" :value="$to" wire:model.live="to" />
        <x-form.select name="status" :label="__('Estado')" :options="$statuses" :value="$status" :placeholder="__('Todos')" wire:model.live="status" />

        @if ($this->hasFilters())
            <button type="button" wire:click="clearFilters" class="cursor-pointer py-2 text-sm underline">{{ __('Quitar filtros') }}</button>
        @endif

        {{-- Estado de carga: aparece mientras Livewire pide al servidor el listado nuevo. --}}
        <p wire:loading.delay role="status" class="py-2 text-sm text-gray-600">{{ __('Cargando…') }}</p>
    </div>

    {{-- Mientras carga, el listado anterior se atenúa para que no se confunda con el nuevo. --}}
    <div wire:loading.class.delay="opacity-50" class="flex flex-col gap-4">
        @if ($this->bookings->isEmpty())
            <p class="text-gray-700">
                {{ $this->hasFilters() ? __('No hay reservas que cumplan el filtro.') : __('No hay reservas que mostrar.') }}
            </p>
        @else
            <table class="w-full bg-white text-left text-sm">
                <thead class="border-b border-gray-200">
                    <tr>
                        <th class="p-3 font-medium">{{ __('Fecha') }}</th>
                        <th class="p-3 font-medium">{{ __('Recursos') }}</th>
                        <th class="p-3 font-medium">{{ __('Estado') }}</th>
                        <th class="p-3 font-medium">{{ __('Total') }}</th>
                        <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->bookings as $booking)
                        <tr wire:key="booking-{{ $booking->id }}" class="border-b border-gray-100">
                            <td class="p-3">{{ $booking->date->format('d/m/Y') }}</td>
                            <td class="p-3">{{ $booking->resources->pluck('name')->join(', ') }}</td>
                            <td class="p-3">{{ $booking->status->label() }}</td>
                            <td class="p-3">@money($booking->total)</td>
                            <td class="p-3">
                                <div class="flex flex-wrap gap-3">
                                    <a href="{{ route('my-bookings.show', $booking) }}" class="underline">{{ __('Ver detalle') }}</a>
                                    @if (in_array($booking->id, $this->cancellableIds, true))
                                        @can('cancel', $booking)
                                            <button
                                                type="button"
                                                wire:click="cancelBooking({{ $booking->id }})"
                                                wire:confirm="{{ __('¿Cancelar la reserva del :date? No se puede deshacer.', ['date' => $booking->date->format('d/m/Y')]) }}"
                                                class="cursor-pointer text-red-700 underline"
                                            >{{ __('Cancelar reserva') }}</button>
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
</div>
