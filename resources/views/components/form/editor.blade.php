{{--
    Editor WYSIWYG (A7) para los formularios Livewire. El comportamiento está en resources/js/editor.js,
    que lee y escribe la propiedad Livewire llamada como el campo. Quien lo usa dentro de un formulario
    que cambia de registro le pone wire:key: el contenido va en wire:ignore y Livewire no lo repinta.
--}}
@props([
    'name',
    'label' => null,
    'id' => null,
])

@php
    $id ??= $name;
    $buttons = [
        'bold' => ['B', __('Negrita'), 'font-bold'],
        'italic' => ['I', __('Cursiva'), 'italic'],
        'underline' => ['U', __('Subrayado'), 'underline'],
        'heading' => ['H', __('Título de sección'), 'font-semibold'],
        'bulletList' => ['•', __('Lista con viñetas'), ''],
        'orderedList' => ['1.', __('Lista numerada'), ''],
    ];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-1']) }} x-data="richEditor({ name: '{{ $name }}', id: '{{ $id }}' })">
    @if ($label)
        {{-- El área de texto no es un campo de formulario: se nombra con aria-labelledby y el clic lo gestiona Alpine. --}}
        <x-form.label :for="$id" :value="$label" id="{{ $id }}-label" x-on:click="focus()" />
    @endif

    <div class="rounded-md border bg-white {{ $errors->has($name) ? 'border-red-600' : 'border-gray-300' }}">
        <div role="toolbar" aria-label="{{ __('Formato del texto') }}" aria-controls="{{ $id }}" class="flex flex-wrap gap-1 border-b border-gray-200 p-1">
            @foreach ($buttons as $command => [$symbol, $title, $style])
                <button
                    type="button"
                    title="{{ $title }}"
                    aria-label="{{ $title }}"
                    {{-- Sin esto, el botón le quitaría el foco al editor en cada clic. --}}
                    x-on:mousedown.prevent
                    x-on:click="run('{{ $command }}')"
                    x-bind:aria-pressed="active.{{ $command }} ? 'true' : 'false'"
                    class="min-w-8 cursor-pointer rounded px-2 py-1 text-sm hover:bg-gray-100 aria-pressed:bg-gray-900 aria-pressed:text-white {{ $style }}"
                >{{ $symbol }}</button>
            @endforeach
        </div>

        <div wire:ignore x-ref="content"></div>
    </div>

    @error($name)
        <p id="{{ $id }}-error" class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
