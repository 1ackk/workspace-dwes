<?php

/**
 * Formulario, validación y acceso de los dos informes del sprint 7, que comparten ReportController,
 * PeriodReportRequest y la vista reports/period con el de ocupación (OccupancyReportTest).
 */

use App\Enums\RoleName;
use App\Models\Space;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
});

dataset('new reports', [
    'incidencias' => ['reports.incidents', 'Informe de incidencias'],
    'resumen' => ['reports.summary', 'Resumen de espacios'],
]);

test('the form offers last month and only the spaces of the manager', function (string $route, string $title) {
    $manager = userWithRole(RoleName::SpaceManager);
    Space::factory()->create(['name' => 'Planta Baja', 'manager_id' => $manager->id]);
    Space::factory()->create(['name' => 'Planta Alta']);

    $this->actingAs($manager)->get(route($route))
        ->assertOk()
        ->assertSee($title)
        ->assertSee('Planta Baja')
        ->assertDontSee('Planta Alta')
        ->assertSee('value="2026-11-01"', false)
        ->assertSee('value="2026-11-30"', false)
        ->assertSee(route("{$route}.pdf"));
})->with('new reports');

test('an invalid period or a foreign space go back to the form of that report', function (string $route) {
    $foreign = Space::factory()->create();

    $this->actingAs(userWithRole(RoleName::SpaceManager))
        ->get(route("{$route}.pdf", ['from' => '2026-11-03', 'to' => '2026-11-02', 'space' => $foreign->id]))
        ->assertRedirect(route($route))
        ->assertSessionHasErrors([
            'to' => 'La fecha final no puede ser anterior a la inicial.',
            'space' => 'No puedes consultar ese espacio.',
        ]);
})->with('new reports');

test('only the manager and the administrator have access', function (string $route, string $title, RoleName $role, int $status) {
    $user = userWithRole($role);

    $this->actingAs($user)->get(route($route))->assertStatus($status);
    $this->actingAs($user)->get(route("{$route}.pdf", ['from' => '2026-11-02', 'to' => '2026-11-03']))->assertStatus($status);
})->with('new reports')->with([
    'usuario' => [RoleName::Member, 403],
    'recepción' => [RoleName::Reception, 403],
    'contable' => [RoleName::Accountant, 403],
    'responsable' => [RoleName::SpaceManager, 200],
    'administrador' => [RoleName::Admin, 200],
]);

test('the layout is not broken: a period without data fits in one or two pages', function (string $route, string $title) {
    $content = $this->actingAs(userWithRole(RoleName::Admin))
        ->get(route("{$route}.pdf", ['from' => '2026-11-02', 'to' => '2026-11-03']))
        ->getContent();

    // Un float en el pie repartía el contenido en muchas páginas casi vacías.
    expect(preg_match_all('#/Type /Page\b#', (string) $content))->toBeLessThanOrEqual(2);
})->with(['incidencias' => ['reports.incidents', ''], 'resumen' => ['reports.summary', ''], 'ocupación' => ['reports.occupancy', '']]);

test('a guest goes to the login', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('new reports');

test('the manager and admin pages link to them', function (string $route, string $title, RoleName $role, string $page) {
    $this->actingAs(userWithRole($role))->get(route($page))->assertSee(route($route));
})->with('new reports')->with([
    [RoleName::SpaceManager, 'manager.index'],
    [RoleName::Admin, 'admin.index'],
]);
