<?php

/**
 * A7: descripciones con formato. Lo importante es que nada de lo que mande el navegador llegue a otro
 * usuario como código.
 */

use App\Enums\RoleName;
use App\Livewire\BookingCalendar;
use App\Livewire\ManageIncidents;
use App\Livewire\ManageResources;
use App\Models\Incident;
use App\Models\Resource;
use App\Support\RichText;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
    $this->admin = userWithRole(RoleName::Admin);
});

describe('cleaning', function () {
    test('keeps what the editor writes', function () {
        $html = '<h3>Uso</h3><p>Con <strong>pizarra</strong>, <em>pantalla</em> y <u>café</u>.</p><ul><li><p>Uno</p></li></ul><ol><li><p>Dos</p></li></ol>';

        expect(RichText::clean($html))->toBe($html);
    });

    test('removes scripts, attributes and any other tag', function (string $attack) {
        expect(RichText::clean($attack))
            ->toContain('Hola')
            ->not->toMatch('/<(script|img|iframe|a|svg|style)\b|\son\w+=|javascript:|style=/i');
    })->with([
        '<p>Hola<script>alert(1)</script></p>',
        '<p onclick="alert(1)">Hola</p>',
        '<p>Hola<img src=x onerror=alert(1)></p>',
        '<p style="position:fixed">Hola</p>',
        '<p>Hola</p><iframe src="https://example.com"></iframe>',
        '<p>Hola <a href="javascript:alert(1)">aquí</a></p>',
        '<p>Hola</p><svg onload=alert(1)>',
    ]);

    test('a description from before the editor is plain text: escaped and with its line breaks', function () {
        expect(RichText::clean("Mide < 5 m & pesa.\nSegunda línea.\n\nOtro párrafo."))
            ->toBe('<p>Mide &lt; 5 m &amp; pesa.<br />Segunda línea.</p><p>Otro párrafo.</p>')
            ->and(RichText::clean('<script>alert(1)</script>'))->toBe('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>');
    });

    test('formatting without text is empty', function (?string $value) {
        expect(RichText::clean($value))->toBe('');
    })->with([null, '', '   ', '<p></p>', '<p>&nbsp;</p>', '<ul><li><p> </p></li></ul>', '<p><script>alert(1)</script></p>']);

    test('cleaning twice changes nothing', function () {
        $once = RichText::clean('<p>"Comillas" & <strong>más</strong></p>');

        expect(RichText::clean($once))->toBe($once);
    });
});

describe('forms', function () {
    test('an incident is saved clean', function () {
        $resource = Resource::factory()->create();

        Livewire::actingAs($this->admin)->test(ManageIncidents::class)->call('create')->set([
            'resourceId' => (string) $resource->id,
            'title' => 'Enchufe sin corriente',
            'description' => '<p>No da <strong onclick="x()">corriente</strong><script>alert(1)</script></p>',
        ])->call('save')->assertHasNoErrors();

        expect(Incident::query()->sole()->description)->toBe('<p>No da <strong>corriente</strong></p>');
    });

    test('the length counts the text and not the tags', function (string $description, string $message) {
        Livewire::actingAs($this->admin)->test(ManageIncidents::class)->call('create')
            ->set('description', $description)
            ->assertHasErrors('description')
            ->assertSee($message);
    })->with([
        'corta con etiquetas' => ['<p><strong>Roto</strong></p>', 'La descripción debe tener al menos 10 caracteres.'],
        'larga' => ['<p>'.str_repeat('a', 5001).'</p>', 'La descripción no puede superar los 5000 caracteres.'],
        'HTML que no cabe en la columna' => [str_repeat('<p><strong>a</strong></p>', 4000), 'La descripción no puede superar los 5000 caracteres.'],
        'vacía con etiquetas' => ['<p></p>', 'Describe qué ha pasado.'],
    ]);

    test('5000 characters with tags are valid', function () {
        Livewire::actingAs($this->admin)->test(ManageIncidents::class)->call('create')
            ->set('description', '<p><strong>'.str_repeat('a', 5000).'</strong></p>')
            ->assertHasNoErrors('description');
    });

    test('editing an old description opens it as paragraphs', function () {
        $resource = Resource::factory()->create(['description' => "Con pizarra.\nY pantalla."]);

        Livewire::actingAs($this->admin)->test(ManageResources::class)
            ->call('edit', $resource->id)
            ->assertSet('description', '<p>Con pizarra.<br />Y pantalla.</p>');
    });
});

describe('showing', function () {
    test('the detail of an incident shows the format and cleans what was already in the database', function () {
        $incident = Incident::factory()->create(['description' => '<p>Va <strong>mal</strong><img src=x onerror=alert(1)></p>']);

        $this->actingAs($this->admin)->get(route('incidents.show', $incident))
            ->assertSee('<p>Va <strong>mal</strong></p>', false)
            ->assertDontSee('onerror', false);
    });

    test('the calendar shows the description of the chosen resource', function () {
        $resource = Resource::factory()->create(['active' => true, 'description' => '<p>Con <em>pizarra</em></p>']);

        Livewire::actingAs($this->admin)->test(BookingCalendar::class)
            ->set('resourceId', $resource->id)
            ->assertSeeHtml('<p>Con <em>pizarra</em></p>');
    });
});
