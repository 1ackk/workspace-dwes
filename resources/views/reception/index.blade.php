<x-layouts::app :title="__('Recepción')">
    <div class="flex flex-col gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Recepción') }}</h1>

        <p class="text-gray-700">{{ __('Página provisional para el rol recepción.') }}</p>

        <a href="{{ route('bookings.index') }}" class="font-medium underline">{{ __('Gestión de reservas') }}</a>
        <a href="{{ route('users.index') }}" class="font-medium underline">{{ __('Usuarios') }}</a>
    </div>
</x-layouts::app>
