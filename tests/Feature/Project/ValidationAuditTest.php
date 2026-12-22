<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Reports\OccupancyReportRequest;
use App\Livewire\BookingCalendar;
use App\Livewire\ManageBookings;
use App\Livewire\ManageIncidents;
use App\Livewire\ManageResources;
use App\Livewire\ManageSpaces;
use App\Livewire\ManageUsers;
use App\Livewire\MyBookings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;
use Spatie\Permission\PermissionRegistrar;

/**
 * Auditoría de validación del sprint 6 (parte 7), convertida en test: en cada formulario de más de
 * dos campos, cada regla de cada campo tiene su propio mensaje (en español, y en inglés gracias a
 * lang/en.json, que comprueba LocalizationTest). Si alguien añade una regla sin mensaje, o un
 * formulario nuevo de más de dos campos sin auditar, este test falla.
 *
 * Los mensajes concretos y los casos de cada campo se prueban en el test de cada formulario.
 */
beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
});

/**
 * Nombre de cada regla tal como lo usa la clave del mensaje ("max:255" → "max", Rule::exists → "exists").
 * Las reglas propias (UniqueResourceName, FinishedMonth…) llevan su mensaje dentro: no cuentan.
 *
 * @param  array<int, mixed>|string  $rules
 * @return list<string>
 */
function ruleNames(array|string $rules): array
{
    $names = [];

    foreach ((array) $rules as $rule) {
        $names = [...$names, ...match (true) {
            is_string($rule) => [Str::before($rule, ':')],
            $rule instanceof ConditionalRules => [...ruleNames($rule->rules()), ...ruleNames($rule->defaultRules())],
            $rule instanceof Exists => ['exists'],
            $rule instanceof Unique => ['unique'],
            $rule instanceof In => ['in'],
            $rule instanceof Enum => ['enum'],
            $rule instanceof Password => ['min'],
            default => [],
        }];
    }

    return array_values(array_diff(array_unique($names), ['nullable', 'sometimes', 'bail']));
}

/**
 * Reglas y mensajes de un formulario, sea un Form Request o un componente Livewire.
 *
 * @param  class-string  $class
 * @param  array<string, mixed>  $state  Propiedades del componente antes de pedir las reglas.
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function formValidation(string $class, array $state = []): array
{
    if (is_subclass_of($class, FormRequest::class)) {
        $request = $class::create('/', 'POST');
        $request->setUserResolver(fn () => User::factory()->make(['id' => 1]));

        return [$request->rules(), $request->messages()];
    }

    /** @var Component $component */
    $component = new $class;

    return (function () use ($state): array {
        foreach ($state as $property => $value) {
            $this->{$property} = $value;
        }

        return [$this->rules(), $this->messages()];
    })->call($component);
}

test('every rule of every form with more than two fields has its own message', function (string $class, array $state) {
    [$rules, $messages] = formValidation($class, $state);

    expect(count($rules))->toBeGreaterThan(2);

    $missing = [];

    foreach ($rules as $field => $fieldRules) {
        foreach (ruleNames($fieldRules) as $rule) {
            if (! array_key_exists("{$field}.{$rule}", $messages)) {
                $missing[] = "{$field}.{$rule}";
            }
        }
    }

    expect($missing)->toBe([]);
})->with([
    'registro' => [RegisterRequest::class, []],
    'login' => [LoginRequest::class, []],
    'alta de recurso' => [ManageResources::class, []],
    'edición de recurso' => [ManageResources::class, ['editingId' => 1]],
    'informe de ocupación' => [OccupancyReportRequest::class, []],
    'alta de espacio' => [ManageSpaces::class, []],
    'edición de espacio' => [ManageSpaces::class, ['editingId' => 1]],
    'apertura de incidencia' => [ManageIncidents::class, []],
    'gestión de incidencia' => [ManageIncidents::class, ['editingId' => 1]],
    'alta de usuario' => [ManageUsers::class, []],
    'edición de usuario' => [ManageUsers::class, ['editingId' => 1]],
    'alta de reserva' => [ManageBookings::class, []],
    'cambio de reserva' => [ManageBookings::class, ['editingId' => 1]],
    'calendario de reservas' => [BookingCalendar::class, []],
    'filtros de mis reservas' => [MyBookings::class, []],
]);

test('every message of a form belongs to a rule that exists', function (string $class, array $state) {
    [$rules, $messages] = formValidation($class, $state);

    $keys = [];

    foreach ($rules as $field => $fieldRules) {
        foreach (ruleNames($fieldRules) as $rule) {
            $keys[] = "{$field}.{$rule}";
        }
    }

    // Un mensaje sin regla suele ser una regla que se quitó o un campo mal escrito.
    expect(array_values(array_diff(array_keys($messages), $keys)))->toBe([]);
})->with([
    'registro' => [RegisterRequest::class, []],
    'login' => [LoginRequest::class, []],
    'alta de recurso' => [ManageResources::class, []],
    'informe de ocupación' => [OccupancyReportRequest::class, []],
    'alta de espacio' => [ManageSpaces::class, []],
    'alta de usuario' => [ManageUsers::class, []],
    'edición de usuario' => [ManageUsers::class, ['editingId' => 1]],
    'alta de reserva' => [ManageBookings::class, []],
    'cambio de reserva' => [ManageBookings::class, ['editingId' => 1]],
    'calendario de reservas' => [BookingCalendar::class, []],
    'filtros de mis reservas' => [MyBookings::class, []],
]);

test('every form of the application with more than two fields is in the audit', function () {
    $audited = [
        RegisterRequest::class, LoginRequest::class, ManageResources::class,
        OccupancyReportRequest::class, ManageSpaces::class, ManageIncidents::class, ManageUsers::class, ManageBookings::class, BookingCalendar::class, MyBookings::class,
    ];

    $classes = [];

    foreach (['Http/Requests' => 'App\\Http\\Requests\\', 'Livewire' => 'App\\Livewire\\'] as $directory => $namespace) {
        foreach (File::allFiles(app_path($directory)) as $file) {
            $classes[] = $namespace.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        }
    }

    $bigForms = array_filter($classes, function (string $class): bool {
        if (! method_exists($class, 'rules')) {
            return false;
        }

        return count(formValidation($class)[0]) > 2;
    });

    expect(array_values(array_diff($bigForms, $audited)))->toBe([]);
});
