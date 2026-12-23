<?php

use App\Enums\RoleName;
use App\Http\Controllers\Account\NotificationSettingsController;
use App\Http\Controllers\Accounting\InvoiceController as AccountingInvoiceController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\IncidentAttachmentController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Manager\ResourceSpreadsheetController;
use App\Http\Controllers\MyBookingController;
use App\Http\Controllers\Reports\IncidentReportController;
use App\Http\Controllers\Reports\OccupancyReportController;
use App\Http\Controllers\Reports\SummaryReportController;
use App\Livewire\BookingCalendar;
use App\Livewire\ManageBookings;
use App\Livewire\ManageIncidents;
use App\Livewire\ManageResources;
use App\Livewire\ManageSpaces;
use App\Livewire\ManageUsers;
use App\Livewire\MyBookings;
use App\Models\Booking;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\Space;
use Illuminate\Support\Facades\Route;

// Zona pública
Route::view('/', 'home')->name('home');

// Idioma (sprint 6): para invitados y usuarios con sesión
Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

// Autenticación: un usuario autenticado es redirigido al panel
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->name('register.store');
});

Route::post('logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Zona privada: un invitado es redirigido al login
Route::middleware('auth')->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // Reservas del usuario con sesión (solo lectura). El listado es Livewire (filtros en vivo)
    Route::livewire('my-bookings', MyBookings::class)->name('my-bookings.index');
    Route::get('my-bookings/{booking}', [MyBookingController::class, 'show'])->name('my-bookings.show');
    Route::get('my-bookings/{booking}/pdf', [MyBookingController::class, 'pdf'])->name('my-bookings.pdf');

    // Mi cuenta → Notificaciones (A2): siempre sobre el usuario autenticado, sin id en la ruta
    Route::get('account/notifications', [NotificationSettingsController::class, 'edit'])->name('account.notifications.edit');
    Route::put('account/notifications', [NotificationSettingsController::class, 'update'])->name('account.notifications.update');

    // Reservar (Livewire): hace falta poder crear reservas (BookingPolicy::create, bookings.create)
    Route::livewire('calendar', BookingCalendar::class)
        ->middleware('can:create,'.Booking::class)
        ->name('calendar');

    // Pago simulado: BookingPolicy::confirm decide con el middleware can
    Route::post('my-bookings/{booking}/confirm', [MyBookingController::class, 'confirm'])
        ->middleware('can:confirm,booking')
        ->name('my-bookings.confirm');

    // Detalle de una factura: InvoicePolicy decide con Gate::authorize en el controlador
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');

    // Incidencias (Livewire, CRUD): entra quien puede abrir una (IncidentPolicy::create); gestionar
    // y borrar los autoriza el componente en cada acción (update y delete)
    Route::livewire('incidents', ManageIncidents::class)
        ->middleware('can:create,'.Incident::class)
        ->name('incidents.index');

    // Gestión de reservas (Livewire, CRUD): entra quien tiene bookings.view-any (recepción,
    // administrador y responsable, que solo consulta las de sus recursos)
    Route::livewire('bookings', ManageBookings::class)
        ->middleware('can:viewAny,'.Booking::class)
        ->name('bookings.index');

    // Usuarios y roles (Livewire, CRUD): consulta quien tiene users.view-any (recepción y
    // administrador); los cambios piden users.manage en cada acción (administrador)
    Route::livewire('users', ManageUsers::class)
        ->middleware('can:users.view-any')
        ->name('users.index');

    // Detalle de una incidencia: IncidentPolicy decide con Gate::authorize en el controlador
    Route::get('incidents/{incident}', [IncidentController::class, 'show'])->name('incidents.show');

    // A8: un adjunto, con el mismo permiso que el detalle
    Route::get('incidents/{incident}/attachments/{file}', IncidentAttachmentController::class)->name('incidents.attachment');
});

// Informes en PDF: el responsable, de sus espacios; el administrador, de todos. El contable saca el de
// ocupación, pero no los que llevan incidencias, porque no las ve (IncidentPolicy::viewAny)
Route::middleware(['auth', 'can:reports.view'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('occupancy', [OccupancyReportController::class, 'create'])->name('occupancy');
    Route::get('occupancy/pdf', [OccupancyReportController::class, 'pdf'])->name('occupancy.pdf');

    Route::middleware('can:viewAny,'.Incident::class)->group(function () {
        Route::get('incidents', [IncidentReportController::class, 'create'])->name('incidents');
        Route::get('incidents/pdf', [IncidentReportController::class, 'pdf'])->name('incidents.pdf');
        Route::get('summary', [SummaryReportController::class, 'create'])->name('summary');
        Route::get('summary/pdf', [SummaryReportController::class, 'pdf'])->name('summary.pdf');
    });
});

// Gestión por rol: otro rol recibe un 403 y un invitado va al login
Route::middleware('auth')->group(function () {
    Route::view('admin', 'admin.index')
        ->middleware('role:'.RoleName::Admin->value)
        ->name('admin.index');

    Route::post('admin/maintenance/{task}', MaintenanceController::class)
        ->whereIn('task', array_keys(MaintenanceController::TASKS))
        ->middleware('role:'.RoleName::Admin->value)
        ->name('admin.maintenance.run');

    // Contabilidad: el grupo filtra por rol y InvoicePolicy decide (viewAny y create)
    Route::middleware('role:'.RoleName::Accountant->value)
        ->prefix('accounting')
        ->name('accounting.')
        ->group(function () {
            Route::get('/', [AccountingInvoiceController::class, 'index'])->name('index');
            Route::post('invoices/generate', [AccountingInvoiceController::class, 'store'])->name('invoices.generate');
        });

    Route::view('reception', 'reception.index')
        ->middleware('role:'.RoleName::Reception->value)
        ->name('reception.index');

    Route::view('manager', 'manager.index')
        ->middleware('role:'.RoleName::SpaceManager->value)
        ->name('manager.index');

    // Gestión de espacios y recursos: el grupo filtra por rol y las policies deciden por espacio
    Route::prefix('manager')
        ->name('manager.')
        ->middleware('role:'.RoleName::SpaceManager->value.'|'.RoleName::Admin->value)
        ->group(function () {
            // A1: exportar e importar recursos con una hoja de cálculo
            Route::get('resources/export', [ResourceSpreadsheetController::class, 'export'])->name('resources.export');
            Route::post('resources/import', [ResourceSpreadsheetController::class, 'import'])->name('resources.import');

            // Recursos (Livewire, CRUD): para entrar, ResourcePolicy::viewAny; crear, editar y borrar
            // los autoriza el componente en cada acción
            Route::livewire('resources', ManageResources::class)
                ->middleware('can:viewAny,'.Resource::class)
                ->name('resources.index');

            // Espacios (Livewire, CRUD): para entrar, SpacePolicy::viewManagement; crear, editar y
            // borrar los autoriza el componente en cada acción (create, update y delete)
            Route::livewire('spaces', ManageSpaces::class)
                ->middleware('can:viewManagement,'.Space::class)
                ->name('spaces.index');
        });
});
