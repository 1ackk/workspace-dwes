@props([
    'name',
    'label' => null,
    'value' => null,
    'rows' => 3,
    'id' => null,
])

@php
    $id ??= $name;
@endphp

<div class="flex flex-col gap-1">
    @if ($label)
        <x-form.label :for="$id" :value="$label" />
    @endif

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        {{ $attributes->merge(['class' => 'rounded-md border border-gray-300 px-3 py-2 text-sm aria-invalid:border-red-600']) }}
    >{{ old($name, $value) }}</textarea>

    @error($name)
        <p id="{{ $id }}-error" class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
