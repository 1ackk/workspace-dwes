<x-layouts::app :title="__('Panel')">
    <div class="flex flex-col gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Panel') }}</h1>

        <p class="text-gray-700">{{ __('Has entrado como :name (:email).', ['name' => auth()->user()->name, 'email' => auth()->user()->email]) }}</p>

        @can('create', \App\Models\Booking::class)
            <a href="{{ route('calendar') }}" class="font-medium underline">{{ __('Reservar un recurso') }}</a>
        @endcan

        {{-- La página de trabajo de cada rol: las rutas exigen el mismo rol. --}}
        @role(\App\Enums\RoleName::Admin->value)
            <a href="{{ route('admin.index') }}" class="font-medium underline">{{ __('Administración') }}</a>
        @endrole
        @role(\App\Enums\RoleName::Reception->value)
            <a href="{{ route('reception.index') }}" class="font-medium underline">{{ __('Recepción') }}</a>
        @endrole
        @role(\App\Enums\RoleName::SpaceManager->value)
            <a href="{{ route('manager.index') }}" class="font-medium underline">{{ __('Gestión de espacios') }}</a>
        @endrole
        @role(\App\Enums\RoleName::Accountant->value)
            <a href="{{ route('accounting.index') }}" class="font-medium underline">{{ __('Contabilidad') }}</a>
        @endrole
    </div>
</x-layouts::app>
