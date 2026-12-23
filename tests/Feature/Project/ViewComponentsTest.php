<?php

/**
 * Sprint 7: revisión de la integración de los cinco tipos de componentes de vista (M8) en los
 * formularios. La matriz de qué pantalla usa cada uno está en docs/componentes.md.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

const REQUIRED_COMPONENTS = ['input', 'date', 'select', 'label', 'checkbox'];

/**
 * Las vistas (sin las de los propios componentes) y su contenido.
 *
 * @return array<string, string>
 */
function screens(): array
{
    return collect(File::allFiles(resource_path('views')))
        ->reject(fn ($file) => str_starts_with($file->getRelativePathname(), 'components/'))
        ->mapWithKeys(fn ($file) => [$file->getRelativePathname() => $file->getContents()])
        ->all();
}

test('the five required components exist, plus the textarea and those of A7 and A8', function () {
    $components = collect(File::files(resource_path('views/components/form')))->map(fn ($file) => $file->getBasename('.blade.php'))->sort()->values()->all();

    expect($components)->toEqualCanonicalizing([...REQUIRED_COMPONENTS, 'textarea', 'editor', 'dropzone']);
});

test('each of them is used in some screen', function (string $component) {
    // La etiqueta la ponen los demás componentes: se usa en todos los campos.
    $places = $component === 'label'
        ? array_map(fn ($file) => $file->getContents(), File::files(resource_path('views/components/form')))
        : screens();

    expect(array_filter($places, fn (string $html) => str_contains($html, "<x-form.{$component} ")))->not->toBeEmpty();
})->with(REQUIRED_COMPONENTS);

test('no screen writes a form field by hand', function () {
    $byHand = array_filter(screens(), fn (string $html) => preg_match('/<(input|select|textarea|label)\b/', $html) === 1);

    expect(array_keys($byHand))->toBe([]);
});

test('every field has a label linked to it and announces its error', function (string $tag) {
    View::share('errors', (new ViewErrorBag)->put('default', new MessageBag(['campo' => ['Mensaje de error.']])));

    $html = Blade::render($tag);

    expect($html)
        ->toContain('<label for="campo"')
        ->toContain('id="campo"')
        ->toContain('aria-invalid="true"')
        ->toContain('aria-describedby="campo-error"')
        ->toContain('id="campo-error"')
        ->toContain('Mensaje de error.');
})->with([
    '<x-form.input name="campo" label="Campo" />',
    '<x-form.date name="campo" label="Campo" />',
    '<x-form.select name="campo" label="Campo" :options="[1 => \'Uno\']" />',
    '<x-form.checkbox name="campo" label="Campo" />',
    '<x-form.textarea name="campo" label="Campo" />',
    '<x-form.dropzone name="campo" label="Campo" />',
]);
