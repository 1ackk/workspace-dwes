{{--
    Subida de archivos arrastrando y soltando (A8). Es un <input type="file"> normal, así que también
    funciona con clic y con teclado: al soltar, los archivos se ponen en ese campo y Livewire los sube.
--}}
@props([
    'name',
    'label' => null,
    'hint' => null,
    'id' => null,
])

@php
    $id ??= $name;
    // Los errores de cada archivo llegan como "uploads.0", "uploads.1"…
    $messages = array_unique([...$errors->get($name), ...\Illuminate\Support\Arr::flatten($errors->get($name.'.*'))]);
@endphp

<div
    class="flex flex-col gap-1"
    x-data="{ over: false, uploading: false, progress: 0 }"
    x-on:livewire-upload-start="uploading = true; progress = 0"
    x-on:livewire-upload-progress="progress = $event.detail.progress"
    x-on:livewire-upload-finish="uploading = false"
    x-on:livewire-upload-error="uploading = false"
    x-on:livewire-upload-cancel="uploading = false"
>
    @if ($label)
        <span class="text-sm font-medium text-gray-700">{{ $label }}</span>
    @endif

    <div
        class="relative flex flex-col items-center gap-1 rounded-md border-2 border-dashed border-gray-300 px-4 py-6 text-center text-sm focus-within:border-gray-900"
        x-bind:class="over && 'border-gray-900 bg-gray-100'"
        x-on:dragover.prevent="over = true"
        x-on:dragleave.prevent="over = false"
        x-on:drop.prevent="over = false; $refs.input.files = $event.dataTransfer.files; $refs.input.dispatchEvent(new Event('change', { bubbles: true }))"
    >
        <x-form.label :for="$id" :value="__('Arrastra aquí los archivos o haz clic para elegirlos')" class="cursor-pointer underline after:absolute after:inset-0" />

        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="file"
            multiple
            x-ref="input"
            @if ($messages !== []) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif
            {{ $attributes->merge(['class' => 'sr-only']) }}
        >

        @if ($hint)
            <p id="{{ $id }}-hint" class="text-gray-600">{{ $hint }}</p>
        @endif

        <progress x-show="uploading" x-cloak x-bind:value="progress" max="100" aria-label="{{ __('Subiendo archivos') }}" class="w-full"></progress>
    </div>

    @if ($messages !== [])
        <div id="{{ $id }}-error" role="alert" class="text-sm text-red-600">
            @foreach ($messages as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif
</div>
