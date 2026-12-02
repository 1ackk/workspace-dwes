<?php

use App\Enums\ResourceType;
use App\Enums\RoleName;
use App\Exports\ResourcesExport;
use App\Imports\ResourcesImport;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\PermissionRegistrar;

/**
 * A1 (sprint 6): exportar e importar recursos con una hoja de cálculo (Laravel Excel).
 */
beforeEach(function () {
    Carbon::setTestNow('2026-12-02 10:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);

    $this->manager = userWithRole(RoleName::SpaceManager);
    $this->space = Space::factory()->create(['manager_id' => $this->manager->id, 'name' => 'Espacio Propio']);
    $this->otherSpace = Space::factory()->create(['name' => 'Espacio Ajeno']);
    $this->desk = Resource::factory()->for($this->space)->create([
        'name' => 'Puesto 1', 'type' => ResourceType::Desk, 'capacity' => 1, 'hourly_rate' => '4.00', 'active' => true,
    ]);
    $this->otherResource = Resource::factory()->for($this->otherSpace)->create(['name' => 'Puesto Ajeno']);
});

/**
 * Un CSV con la cabecera de la exportación y las filas dadas.
 *
 * @param  list<string>  $rows
 */
function resourcesCsv(array $rows, string $name = 'recursos.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, implode("\n", ['espacio,nombre,tipo,capacidad,tarifa_por_hora,activo', ...$rows])."\n");
}

function importResources($test, ?UploadedFile $file, ?User $user = null)
{
    return $test->actingAs($user ?? $test->manager)
        ->from(route('manager.resources.index'))
        ->post(route('manager.resources.import'), ['file' => $file]);
}

describe('export', function () {
    test('the manager downloads an xlsx file with the resources of their spaces', function () {
        $response = $this->actingAs($this->manager)
            ->get(route('manager.resources.export'))
            ->assertOk()
            ->assertDownload('recursos-2026-12-02.xlsx');

        // Un xlsx es un zip: empieza por "PK".
        expect(substr((string) file_get_contents($response->getFile()->getPathname()), 0, 2))->toBe('PK');
    });

    test('has the columns of the import and one row per resource of the user', function () {
        Resource::factory()->for($this->space)->create([
            'name' => 'Sala Azul', 'type' => ResourceType::Room, 'capacity' => 8, 'hourly_rate' => '12.50', 'active' => false,
        ]);

        $sheet = Excel::toArray(new ResourcesImport($this->manager), resourcesFile(new ResourcesExport($this->manager)))[0];

        // toEqual: la hoja puede devolver 4 o 4.0 según cómo guarde el número.
        expect($sheet)->toEqual([
            ['espacio' => 'Espacio Propio', 'nombre' => 'Puesto 1', 'tipo' => 'desk', 'capacidad' => 1, 'tarifa_por_hora' => 4, 'activo' => 1],
            ['espacio' => 'Espacio Propio', 'nombre' => 'Sala Azul', 'tipo' => 'room', 'capacidad' => 8, 'tarifa_por_hora' => 12.5, 'activo' => 0],
        ]);
    });

    test('the administrator exports the resources of every space', function () {
        $names = (new ResourcesExport(userWithRole(RoleName::Admin)))->query()->pluck('name')->all();

        expect($names)->toContain('Puesto 1', 'Puesto Ajeno');
    });

    test('the list links to the export and has the import form', function () {
        $this->actingAs($this->manager)
            ->get(route('manager.resources.index'))
            ->assertSee(route('manager.resources.export'))
            ->assertSee(route('manager.resources.import'))
            ->assertSee('enctype="multipart/form-data"', false);
    });
});

/**
 * La exportación guardada como archivo xlsx subido, para volver a importarla.
 */
function resourcesFile(ResourcesExport $export): UploadedFile
{
    return UploadedFile::fake()->createWithContent('recursos.xlsx', Excel::raw($export, ExcelFormat::XLSX));
}

describe('import', function () {
    test('creates the new resources and updates the existing ones by space and name', function () {
        importResources($this, resourcesCsv([
            'Espacio Propio,Sala Azul,room,8,12.50,1',
            'Espacio Propio,puesto 1,desk,2,5,0',
        ]))
            ->assertRedirect(route('manager.resources.index'))
            ->assertSessionHas('status', 'Importación terminada: 1 recursos nuevos, 1 actualizados y 0 sin cambios.');

        $room = Resource::query()->where('name', 'Sala Azul')->firstOrFail();
        expect($room->space_id)->toBe($this->space->id)
            ->and($room->type)->toBe(ResourceType::Room)
            ->and($room->capacity)->toBe(8)
            ->and($room->hourly_rate)->toBe('12.50')
            ->and($room->active)->toBeTrue();

        // "puesto 1" es el mismo recurso que "Puesto 1": se actualiza y conserva su nombre.
        $this->desk->refresh();
        expect($this->desk->name)->toBe('Puesto 1')
            ->and($this->desk->capacity)->toBe(2)
            ->and($this->desk->hourly_rate)->toBe('5.00')
            ->and($this->desk->active)->toBeFalse()
            ->and(Resource::count())->toBe(3);
    });

    test('the exported file can be imported again without changes', function () {
        importResources($this, resourcesFile(new ResourcesExport($this->manager)))
            ->assertSessionHas('status', 'Importación terminada: 0 recursos nuevos, 0 actualizados y 1 sin cambios.');
    });

    test('an empty "activo" creates an active resource and keeps it as it was when updating', function () {
        $this->desk->update(['active' => false]);

        importResources($this, resourcesCsv([
            'Espacio Propio,Sala Nueva,room,4,10,',
            'Espacio Propio,Puesto 1,desk,1,4,',
        ]));

        expect(Resource::query()->where('name', 'Sala Nueva')->firstOrFail()->active)->toBeTrue()
            ->and($this->desk->fresh()?->active)->toBeFalse();
    });

    test('all or nothing: an invalid row stops the whole import and says which row and why', function () {
        importResources($this, resourcesCsv([
            'Espacio Propio,Sala Buena,room,4,10,1',
            'Espacio Propio,Sala Mala,garage,-1,10,1',
        ]))
            ->assertRedirect(route('manager.resources.index'))
            ->assertSessionHas('import_errors', [
                'Fila 3: El tipo no es válido.',
                'Fila 3: La capacidad no puede ser negativa.',
            ]);

        expect(Resource::query()->where('name', 'Sala Buena')->exists())->toBeFalse();
    });

    test('rejects each invalid value with its message', function (string $row, string $message) {
        importResources($this, resourcesCsv([$row]))
            ->assertSessionHas('import_errors', fn (array $errors) => in_array('Fila 2: '.$message, $errors, true));

        expect(Resource::count())->toBe(2);
    })->with([
        'sin espacio' => [',Sala,room,4,10,1', 'El espacio es obligatorio.'],
        'espacio ajeno' => ['Espacio Ajeno,Sala,room,4,10,1', 'El espacio no existe o no lo gestionas.'],
        'espacio que no existe' => ['Planta 9,Sala,room,4,10,1', 'El espacio no existe o no lo gestionas.'],
        'sin nombre' => ['Espacio Propio,,room,4,10,1', 'El nombre es obligatorio.'],
        'nombre largo' => ['Espacio Propio,'.str_repeat('a', 256).',room,4,10,1', 'El nombre no puede superar los 255 caracteres.'],
        'sin tipo' => ['Espacio Propio,Sala,,4,10,1', 'El tipo es obligatorio.'],
        'tipo que no existe' => ['Espacio Propio,Sala,garage,4,10,1', 'El tipo no es válido.'],
        'sin capacidad' => ['Espacio Propio,Sala,room,,10,1', 'La capacidad es obligatoria.'],
        'capacidad decimal' => ['Espacio Propio,Sala,room,4.5,10,1', 'La capacidad debe ser un número entero.'],
        'capacidad negativa' => ['Espacio Propio,Sala,room,-1,10,1', 'La capacidad no puede ser negativa.'],
        'capacidad excesiva' => ['Espacio Propio,Sala,room,65536,10,1', 'La capacidad no puede superar 65535.'],
        'sin tarifa' => ['Espacio Propio,Sala,room,4,,1', 'La tarifa por hora es obligatoria.'],
        'tarifa no numérica' => ['Espacio Propio,Sala,room,4,gratis,1', 'La tarifa por hora debe ser un número.'],
        'tarifa con tres decimales' => ['Espacio Propio,Sala,room,4,1.234,1', 'La tarifa por hora admite como máximo dos decimales.'],
        'tarifa negativa' => ['Espacio Propio,Sala,room,4,-1,1', 'La tarifa por hora no puede ser negativa.'],
        'tarifa excesiva' => ['Espacio Propio,Sala,room,4,1000000,1', 'La tarifa por hora no puede superar 999999.99.'],
        'activo no booleano' => ['Espacio Propio,Sala,room,4,10,quizá', 'El valor de "activo" debe ser 1 o 0.'],
    ]);

    test('the same resource twice in the file is an error', function () {
        importResources($this, resourcesCsv([
            'Espacio Propio,Sala Azul,room,8,12,1',
            'Espacio Propio,SALA AZUL,room,6,10,1',
        ]))->assertSessionHas('import_errors', ['Fila 3: El recurso ya aparece en la fila 2.']);

        expect(Resource::query()->where('name', 'Sala Azul')->exists())->toBeFalse();
    });

    test('a file with only the heading has no rows', function () {
        importResources($this, resourcesCsv([]))
            ->assertSessionHas('import_errors', ['El archivo no tiene filas.']);
    });

    test('the administrator imports into any space', function () {
        importResources($this, resourcesCsv(['Espacio Ajeno,Sala Ajena,room,4,10,1']), userWithRole(RoleName::Admin))
            ->assertSessionHas('status');

        expect(Resource::query()->where('name', 'Sala Ajena')->value('space_id'))->toBe($this->otherSpace->id);
    });

    test('the messages of the rows follow the language of the user', function () {
        $this->manager->update(['locale' => 'en']);

        importResources($this, resourcesCsv(['Espacio Propio,Sala,room,-1,10,1']))
            ->assertSessionHas('import_errors', ['Row 2: The capacity cannot be negative.']);
    });
});

describe('the file', function () {
    test('rejects a missing file, another extension or a file too big', function (?Closure $file, string $message) {
        importResources($this, $file === null ? null : $file())
            ->assertSessionHasErrors(['file' => $message]);
    })->with([
        'sin archivo' => [null, 'Elige el archivo que quieres importar.'],
        'pdf' => [fn () => UploadedFile::fake()->create('recursos.pdf', 10, 'application/pdf'), 'El archivo debe ser una hoja de cálculo xlsx o csv.'],
        'demasiado grande' => [fn () => UploadedFile::fake()->create('recursos.csv', 3000, 'text/csv'), 'El archivo no puede pesar más de 2048 KB.'],
    ]);

    test('a damaged xlsx is reported without a 500', function () {
        importResources($this, UploadedFile::fake()->createWithContent('recursos.xlsx', 'esto no es un xlsx'))
            ->assertRedirect(route('manager.resources.index'))
            ->assertSessionHas('import_errors', ['No se ha podido leer el archivo. Comprueba que es una hoja de cálculo xlsx o csv.']);
    });
});

describe('access', function () {
    test('roles that do not manage resources receive a 403', function (RoleName $role) {
        $user = userWithRole($role);

        $this->actingAs($user)->get(route('manager.resources.export'))->assertForbidden();
        importResources($this, resourcesCsv(['Espacio Propio,Sala,room,4,10,1']), $user)->assertForbidden();

        expect(Resource::count())->toBe(2);
    })->with([
        'usuario' => RoleName::Member,
        'recepción' => RoleName::Reception,
        'contable' => RoleName::Accountant,
    ]);

    test('a guest goes to the login', function () {
        $this->get(route('manager.resources.export'))->assertRedirect(route('login'));
        $this->post(route('manager.resources.import'))->assertRedirect(route('login'));
    });
});
