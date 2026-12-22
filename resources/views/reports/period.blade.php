{{-- Formulario común de los informes por periodo: ReportController decide título, texto y destino. --}}
<x-layouts::app :title="$title">
    <div class="flex max-w-xl flex-col gap-6">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>

        <p class="text-sm text-gray-700">
            {{ $description }} {{ __('Como mucho :max días.', ['max' => $maxDays]) }}
        </p>

        @if ($spaces === [])
            <p class="text-gray-700">{{ __('No gestionas ningún espacio.') }}</p>
        @else
            {{-- GET: el informe no cambia nada y así el enlace se puede guardar o compartir. --}}
            <form method="GET" action="{{ $pdfUrl }}" class="flex flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.date name="from" :label="__('Desde')" :value="$from" required />
                    <x-form.date name="to" :label="__('Hasta (incluido)')" :value="$to" required />
                </div>

                <x-form.select name="space" :label="__('Espacio')" :options="$spaces" :placeholder="__('Todos mis espacios')" />

                <button type="submit" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 sm:self-start">{{ __('Descargar PDF') }}</button>
            </form>
        @endif
    </div>
</x-layouts::app>
