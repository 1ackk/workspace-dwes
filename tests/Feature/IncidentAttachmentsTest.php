<?php

/**
 * A8: adjuntos de las incidencias.
 */

use App\Enums\IncidentStatus;
use App\Enums\RoleName;
use App\Livewire\ManageIncidents;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\Space;
use App\Services\Incidents\IncidentAttachments;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Storage::fake(IncidentAttachments::DISK);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->member = userWithRole(RoleName::Member);
    $this->manager = userWithRole(RoleName::SpaceManager);
    $this->room = Resource::factory()->for(Space::factory()->create(['manager_id' => $this->manager->id]))->create();
    $this->incident = Incident::factory()->for($this->member, 'user')->for($this->room, 'resource')->create();
});

function photo(string $name = 'foto.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 40, 30);
}

function pdfFile(string $name = 'parte.pdf', int $kilobytes = 20): UploadedFile
{
    return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
}

/**
 * El formulario de alta relleno, sin archivos.
 */
function incidentFormFor($test)
{
    return Livewire::actingAs($test->member)->test(ManageIncidents::class)->call('create')->set([
        'resourceId' => (string) $test->room->id,
        'title' => 'Enchufe sin corriente',
        'description' => '<p>El enchufe junto a la ventana no da corriente.</p>',
    ]);
}

describe('uploading', function () {
    test('the files are saved with the new incident, in the private disk and with another name', function () {
        incidentFormFor($this)->set('uploads', [photo(), pdfFile()])->assertHasNoErrors()->call('save')->assertHasNoErrors();

        $incident = Incident::query()->where('title', 'Enchufe sin corriente')->sole();

        expect($incident->attachments)->toHaveCount(2)
            ->and(array_column($incident->attachments, 'name'))->toBe(['foto.jpg', 'parte.pdf'])
            ->and($incident->attachments[0]['mime'])->toBe('image/jpeg')
            ->and($incident->attachments[0]['file'])->not->toBe('foto.jpg');

        foreach ($incident->attachments as $attachment) {
            Storage::disk(IncidentAttachments::DISK)->assertExists("incidents/{$incident->id}/{$attachment['file']}");
        }
    });

    test('an incident without files is still valid', function () {
        incidentFormFor($this)->call('save')->assertHasNoErrors();

        expect(Incident::query()->where('title', 'Enchufe sin corriente')->sole()->attachments)->toBeEmpty();
    });

    test('a wrong file says why as soon as it is dropped, and nothing is saved', function (Closure $file, string $message) {
        incidentFormFor($this)->set('uploads', [$file()])
            ->assertHasErrors('uploads.0')
            ->assertSee($message)
            ->call('save')
            ->assertHasErrors('uploads.0');

        expect(Incident::query()->count())->toBe(1);
    })->with([
        'tipo no admitido' => [fn () => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'), 'Solo se admiten imágenes JPG, PNG o WebP y documentos PDF.'],
        'SVG, que puede llevar scripts' => [fn () => UploadedFile::fake()->createWithContent('dibujo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'Solo se admiten'],
        'demasiado grande' => [fn () => pdfFile('grande.pdf', 5121), 'Cada archivo puede ocupar 5 MB como mucho.'],
    ]);

    test('more than five files are rejected', function () {
        incidentFormFor($this)->set('uploads', array_map(fn (int $i) => photo("{$i}.jpg"), range(1, 6)))
            ->assertHasErrors('uploads')
            ->assertSee('Demasiados archivos: caben 5 más.');
    });

    test('removing the wrong file clears its error and keeps the errors of other fields', function () {
        $form = incidentFormFor($this)->set('title', 'Mal')->set('uploads', [UploadedFile::fake()->create('virus.exe', 10)])->assertHasErrors(['title', 'uploads.0']);

        $form->call('_removeUpload', 'uploads', $form->get('uploads')[0]->getFilename())
            ->assertHasNoErrors(['uploads', 'uploads.0'])
            ->assertHasErrors('title');
    });

    test('if PHP rejects the upload, the message says what to do', function () {
        incidentFormFor($this)->call('_uploadErrored', 'uploads', null, true)
            ->assertHasErrors('uploads')
            ->assertSee('No se ha podido subir el archivo. Cada uno puede ocupar 5 MB como mucho.');
    });
});

describe('managing', function () {
    beforeEach(function () {
        IncidentAttachments::add($this->incident, [photo('1.jpg'), photo('2.jpg'), photo('3.jpg'), photo('4.jpg')]);
        $this->file = $this->incident->attachments[0]['file'];
    });

    test('the manager adds files up to five in total', function () {
        $form = Livewire::actingAs($this->manager)->test(ManageIncidents::class)
            ->call('edit', $this->incident->id)
            ->set('description', '<p>Se apaga a los dos minutos.</p>')
            ->set('uploads', [photo('5.jpg'), photo('6.jpg')])
            ->assertSee('Demasiados archivos: caben 1 más.');

        $form->call('_removeUpload', 'uploads', $form->get('uploads')[1]->getFilename())->call('save')->assertHasNoErrors();

        expect(array_column($this->incident->fresh()->attachments, 'name'))->toBe(['1.jpg', '2.jpg', '3.jpg', '4.jpg', '5.jpg']);
    });

    test('the manager removes a file, from the list and from the disk', function () {
        Livewire::actingAs($this->manager)->test(ManageIncidents::class)
            ->call('edit', $this->incident->id)
            ->call('removeAttachment', $this->file)
            ->assertDontSee('1.jpg');

        expect($this->incident->fresh()->attachments)->toHaveCount(3);
        Storage::disk(IncidentAttachments::DISK)->assertMissing("incidents/{$this->incident->id}/{$this->file}");
    });

    test('the author, who cannot manage it, cannot remove files', function () {
        Livewire::actingAs($this->member)->test(ManageIncidents::class)->call('removeAttachment', $this->file)->assertNotFound();

        expect($this->incident->fresh()->attachments)->toHaveCount(4);
    });

    test('a file that is not in the list is ignored', function () {
        IncidentAttachments::remove($this->incident, '../../.env');

        expect($this->incident->fresh()->attachments)->toHaveCount(4);
    });

    test('deleting the incident deletes its files', function () {
        $this->incident->update(['status' => IncidentStatus::Open]);
        Livewire::actingAs($this->member)->test(ManageIncidents::class)->call('delete', $this->incident->id);

        expect(Storage::disk(IncidentAttachments::DISK)->allFiles('incidents'))->toBe([]);
    });
});

describe('opening', function () {
    beforeEach(function () {
        IncidentAttachments::add($this->incident, [photo('Foto del año.jpg')]);
        $this->url = route('incidents.attachment', [$this->incident, $this->incident->attachments[0]['file']]);
    });

    test('whoever sees the incident opens its files', function (string $who) {
        $this->actingAs($this->{$who})->get($this->url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('incidents.show', $this->incident))->assertSee($this->url)->assertSee('Foto del año.jpg');
    })->with(['member', 'manager']);

    test('nobody else does', function () {
        $this->get($this->url)->assertRedirect(route('login'));
        $this->actingAs(userWithRole(RoleName::Member))->get($this->url)->assertForbidden();
        $this->actingAs(userWithRole(RoleName::SpaceManager))->get($this->url)->assertForbidden();
        $this->actingAs(userWithRole(RoleName::Accountant))->get($this->url)->assertForbidden();
    });

    test('a file of another incident, or one missing from the disk, is a 404', function () {
        $other = Incident::factory()->for($this->member, 'user')->for($this->room, 'resource')->create();

        $this->actingAs($this->member)->get(route('incidents.attachment', [$other, $this->incident->attachments[0]['file']]))->assertNotFound();

        Storage::disk(IncidentAttachments::DISK)->deleteDirectory('incidents');
        $this->get($this->url)->assertNotFound();
    });
});
