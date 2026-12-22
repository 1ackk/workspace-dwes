<x-layouts::app :title="__('Incidencia')">
    <div class="flex flex-col gap-6">
        <h1 class="text-2xl font-semibold">{{ $incident->title }}</h1>

        <dl class="grid grid-cols-2 gap-2 text-sm sm:max-w-md">
            <dt class="font-medium">{{ __('Estado') }}</dt>
            <dd>{{ $incident->status->label() }}</dd>

            <dt class="font-medium">{{ __('Recurso') }}</dt>
            <dd>{{ $incident->resource->name }}</dd>

            <dt class="font-medium">{{ __('Espacio') }}</dt>
            <dd>{{ $incident->resource->space->name }}</dd>

            <dt class="font-medium">{{ __('Abierta por') }}</dt>
            <dd>{{ $incident->user?->name ?? '—' }}</dd>

            <dt class="font-medium">{{ __('Fecha') }}</dt>
            <dd>{{ $incident->created_at?->format('d/m/Y H:i') ?? '—' }}</dd>

            @if ($incident->resolved_at)
                <dt class="font-medium">{{ __('Resuelta el') }}</dt>
                <dd>{{ $incident->resolved_at->format('d/m/Y H:i') }}</dd>
            @endif
        </dl>

        <section class="flex flex-col gap-2">
            <h2 class="text-lg font-semibold">{{ __('Descripción') }}</h2>
            {{-- Sin escapar porque RichText::clean() solo deja las etiquetas del editor (A7). --}}
            <div class="rich-text text-sm text-gray-800">{!! \App\Support\RichText::clean($incident->description) !!}</div>
        </section>

        @if ($incident->attachments)
            <section class="flex flex-col gap-2">
                <h2 class="text-lg font-semibold">{{ __('Adjuntos') }}</h2>
                <ul class="flex flex-wrap gap-4 text-sm">
                    @foreach ($incident->attachments as $attachment)
                        <li class="w-40">
                            <a href="{{ route('incidents.attachment', [$incident, $attachment['file']]) }}" target="_blank" class="flex flex-col gap-1 underline">
                                @if (str_starts_with($attachment['mime'], 'image/'))
                                    <img src="{{ route('incidents.attachment', [$incident, $attachment['file']]) }}" alt="" loading="lazy" class="h-28 w-40 rounded-md border border-gray-200 object-cover">
                                @endif
                                <span class="truncate">{{ $attachment['name'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts::app>
