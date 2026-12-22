<?php

use App\Http\Controllers\Accounting\InvoiceController;
use App\Http\Controllers\Admin\MaintenanceController;

/**
 * Recuento de los mínimos del proyecto buscando en el código, para que una clase de más o de menos
 * se note en los tests. El listener y el job de Telegram son la ampliación A2, y la exportación e
 * importación de recursos, la A1: van aparte del núcleo. Que cada texto tenga traducción lo comprueba
 * LocalizationTest.
 */
function phpFilesIn(string $directory): array
{
    return glob(app_path($directory).'/*.php') ?: [];
}

function filesContaining(string $directory, string $needle): array
{
    return array_values(array_filter(phpFilesIn($directory), fn (string $file) => str_contains((string) file_get_contents($file), $needle)));
}

test('5 events', function () {
    expect(phpFilesIn('Events'))->toHaveCount(5);
});

test('5 listeners of the core plus 1 of A2 (Telegram)', function () {
    $listeners = array_map('basename', phpFilesIn('Listeners'));

    expect($listeners)->toHaveCount(6)
        ->and(array_values(array_diff($listeners, ['SendBookingConfirmedTelegram.php'])))->toHaveCount(5);
});

test('5 jobs of the core (3 queued) plus 1 of A2 (Telegram, queued)', function () {
    $jobs = array_map('basename', filesContaining('Jobs', 'implements ShouldQueue'));
    $queued = array_map('basename', filesContaining('Jobs', 'onQueue(self::QUEUE)'));

    expect($jobs)->toHaveCount(6)
        ->and(array_values(array_diff($jobs, ['SendBookingConfirmedTelegramJob.php'])))->toHaveCount(5)
        ->and(array_values(array_diff($queued, ['SendBookingConfirmedTelegramJob.php'])))->toHaveCount(3);
});

test('5 mails', function () {
    expect(filesContaining('Mail', 'extends Mailable'))->toHaveCount(5);
});

test('7 commands, 3 of them called from the code', function () {
    expect(filesContaining('Console/Commands', 'protected $signature'))->toHaveCount(7)
        ->and(MaintenanceController::TASKS)->toHaveCount(2)
        ->and(InvoiceController::COMMAND)->toBe('invoices:generate');
});

test('7 scopes', function () {
    $scopes = 0;

    foreach (phpFilesIn('Models') as $file) {
        $scopes += substr_count((string) file_get_contents($file), '#[Scope]');
    }

    expect($scopes)->toBe(7);
});

test('7 Livewire classes, 5 of them CRUD', function () {
    expect(array_map('basename', phpFilesIn('Livewire')))->toBe(['BookingCalendar.php', 'ManageBookings.php', 'ManageIncidents.php', 'ManageResources.php', 'ManageSpaces.php', 'ManageUsers.php', 'MyBookings.php'])
        ->and(array_map('basename', filesContaining('Livewire', 'public function delete(')))->toBe(['ManageBookings.php', 'ManageIncidents.php', 'ManageResources.php', 'ManageSpaces.php', 'ManageUsers.php']);
});

test('5 PDF documents: 2 simple (invoice and booking confirmation) and 3 complex reports', function () {
    expect(array_map('basename', glob(resource_path('views/pdf/*.blade.php')) ?: []))
        ->toBe(['booking.blade.php', 'incidents.blade.php', 'invoice.blade.php', 'occupancy.blade.php', 'summary.blade.php'])
        // Los sencillos los pinta el controlador del propio registro; los complejos, un informe.
        ->and(array_map('basename', filesContaining('Http/Controllers', 'Pdf::loadView(\'')))->toEqualCanonicalizing(['InvoiceController.php', 'MyBookingController.php'])
        ->and(array_map('basename', filesContaining('Http/Controllers/Reports', 'extends ReportController')))
        ->toBe(['IncidentReportController.php', 'OccupancyReportController.php', 'SummaryReportController.php']);
});

test('bilingual: Spanish and English, with Spanish as the fallback', function () {
    expect(array_keys(config('app.available_locales')))->toBe(['es', 'en'])
        ->and(config('app.fallback_locale'))->toBe('es')
        ->and(lang_path('en.json'))->toBeFile()
        ->and(lang_path('es/validation.php'))->toBeFile();
});

test('A1: one export and one import of resources with a spreadsheet', function () {
    expect(array_map('basename', phpFilesIn('Exports')))->toBe(['ResourcesExport.php'])
        ->and(array_map('basename', phpFilesIn('Imports')))->toBe(['ResourcesImport.php']);
});

test('A6: every Livewire class changes its language live', function () {
    expect(filesContaining('Livewire', 'Concerns\\WithLiveLocale;'))->toBe(phpFilesIn('Livewire'));
});

test('A7 and A8: the editor is in resources and incidents, and the drop zone in incidents', function () {
    $screensWith = fn (string $tag): array => array_values(array_map('basename', array_filter(
        glob(resource_path('views/livewire/*.blade.php')) ?: [],
        fn (string $file) => str_contains((string) file_get_contents($file), $tag),
    )));

    expect($screensWith('<x-form.editor '))->toBe(['manage-incidents.blade.php', 'manage-resources.blade.php'])
        ->and($screensWith('<x-form.dropzone '))->toBe(['manage-incidents.blade.php']);
});

test('composer dev listens to the mail queue, where every mail and notice goes', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    $dev = implode(' ', $composer['scripts']['dev']);

    expect($dev)->toContain('queue:listen --queue=mail,default');
});
