<x-layouts::app :title="__('Gestión de espacios')">
    <div class="flex flex-col gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Gestión de espacios') }}</h1>

        <p class="text-gray-700">{{ __('Los espacios que tienes a tu cargo, sus recursos, sus reservas y sus informes.') }}</p>

        <a href="{{ route('manager.spaces.index') }}" class="font-medium underline">{{ __('Mis espacios') }}</a>
        <a href="{{ route('manager.resources.index') }}" class="font-medium underline">{{ __('Recursos de mis espacios') }}</a>
        <a href="{{ route('bookings.index') }}" class="font-medium underline">{{ __('Reservas de mis recursos') }}</a>
        <a href="{{ route('reports.occupancy') }}" class="font-medium underline">{{ __('Informe de ocupación (PDF)') }}</a>
        <a href="{{ route('reports.incidents') }}" class="font-medium underline">{{ __('Informe de incidencias (PDF)') }}</a>
        <a href="{{ route('reports.summary') }}" class="font-medium underline">{{ __('Resumen de espacios (PDF)') }}</a>
    </div>
</x-layouts::app>
