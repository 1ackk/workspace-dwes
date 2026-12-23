# Auditoría de validación y tests (sprints 6 y 7)

Revisión de todos los formularios de **más de dos campos**: qué valida cada campo, que cada regla tenga su
propio mensaje (en español y, con `lang/en.json`, en inglés) y qué test lo comprueba. Al final, dónde
están los tests de componentes CRUD, autorización, PDF y traducciones.

## Cómo se mantiene

La auditoría no es solo este documento: `tests/Feature/Project/ValidationAuditTest.php` la convierte en
test.

- **Cada regla tiene su mensaje**: para cada formulario de la tabla, lee `rules()` y `messages()` y
  comprueba que existe la clave `campo.regla` de cada regla (`max:255` → `name.max`,
  `Rule::exists` → `resourceId.exists`). Las reglas propias (`UniqueResourceName`, `FinishedMonth`,
  `RichTextLength`) llevan el mensaje dentro.
- **No sobra ningún mensaje**: un mensaje sin regla suele ser una regla que se quitó o un campo mal
  escrito.
- **Ningún formulario se queda fuera**: busca en `app/Http/Requests` y `app/Livewire` las clases con más
  de dos campos y falla si alguna no está en la lista auditada.

`LocalizationTest` comprueba además que todos esos mensajes tienen traducción al inglés.

## Formularios auditados

| Formulario | Clase | Campos | Test de los mensajes |
|---|---|---|---|
| Registro | `Auth\RegisterRequest` | name, email, password (+ confirmación) | `Auth/RegistrationTest` "rejects each invalid field…" |
| Login | `Auth\LoginRequest` | email, password, remember | `Auth/AuthenticationTest` "rejects each invalid field…" |
| Alta y edición de recurso | `Livewire\ManageResources` | spaceId, name, description, type, capacity, hourlyRate, active | `Livewire/ManageResourcesTest` |
| Alta y edición de usuario | `Livewire\ManageUsers` | name, email, role, locale, password (+ confirmación) | `Livewire/ManageUsersTest` |
| Alta y cambio de reserva | `Livewire\ManageBookings` | userId (al crear) y, por línea, resourceId, day, start, end | `Livewire/ManageBookingsTest` "validates every field…" |
| Informes por periodo (ocupación, incidencias y resumen) | `Reports\PeriodReportRequest` | from, to, space | `Reports/OccupancyReportTest` "rejects an invalid period…" y `Reports/ReportAccessTest` |
| Alta y edición de espacio | `Livewire\ManageSpaces` | name, description, location, noticeHours (+ opensAt, closesAt, managerId al crear) | `Livewire/ManageSpacesTest` "rejects invalid data…" |
| Apertura y gestión de incidencia | `Livewire\ManageIncidents` | title, description, uploads (+ resourceId al abrir, status al gestionar) | `Livewire/ManageIncidentsTest` "rejects invalid data…" |
| Calendario de reservas | `Livewire\BookingCalendar` | resourceId, day, selectionStart, selectionEnd | `Livewire/BookingCalendarTest` "each invalid field shows its message…" |
| Filtros de mis reservas | `Livewire\MyBookings` | from, to, status | `MyBookingsTest` (validación de filtros) |

Formularios de uno o dos campos, fuera de la auditoría pero con mensajes propios: notificaciones de
Telegram (`UpdateNotificationSettingsRequest`), generar facturas (`GenerateInvoicesRequest`) e idioma
(`LocaleController`).

## Qué se ha cambiado

1. **Se valida el texto recortado en Livewire** (`ManageSpaces`, `ManageIncidents`). Las peticiones de
   Livewire no pasan por el middleware `TrimStrings`, y los componentes validaban el texto tal cual y
   lo recortaban al guardar. Dos fallos reales:
   - `"  Espacio Ajeno  "` pasaba la regla `unique` (no existe con espacios) y al guardarse como
     `"Espacio Ajeno"` chocaba con el índice único de `spaces.name`: error 500 en vez de un mensaje.
   - `"   Mal   "` cumplía `min:5` y se guardaba `"Mal"`, un título de 3 caracteres.

   Ahora `save()` recorta primero (`trimText()`) y valida lo que se va a guardar. Hay casos de test para
   los dos.
2. **Login: longitud máxima del correo** (`max:255`, con su mensaje), igual que en el registro.
3. **Tests de mensaje por campo** donde solo se comprobaba que el campo daba error: registro, login,
   recursos (con los casos que faltaban: vacíos, demasiado largos, máximos) y calendario.

## Decisiones

- **Los mensajes se escriben en `messages()` aunque `lang/es/validation.php` ya traduzca los de
  Laravel**: el mensaje propio dice qué hacer ("Elige el recurso afectado.") y el genérico solo qué
  falla ("El campo resource id es obligatorio.").
- **`BookingCalendar.resourceId.integer`** no se puede provocar desde el navegador: la propiedad es
  `?int` y Livewire rechaza otro tipo antes de validar. El mensaje se mantiene por si cambia el tipo.
- **Reglas de contraseña de producción** (`Password::defaults()`: mayúsculas, símbolos, filtraciones)
  usan los mensajes de `lang/es/validation.php`; en desarrollo y tests solo se exigen 8 caracteres.

## Tests por tipo (sprints 6 y 7)

| Qué pide el sprint | Dónde |
|---|---|
| Componentes CRUD Livewire | `tests/Feature/Livewire/ManageSpacesTest.php`, `ManageResourcesTest.php`, `ManageUsersTest.php`, `ManageBookingsTest.php`, `ManageIncidentsTest.php` (listar, crear, editar, borrar, validación, permisos); `MyBookingsTest.php` |
| Autorización | `tests/Feature/Policies/*` (las cinco policies, matriz por rol) y los bloques "access"/"denied" de cada pantalla, informe y PDF |
| PDF | `tests/Feature/InvoiceShowTest.php` (describe "pdf") `tests/Feature/MyBookingPdfTest.php` y `tests/Feature/Reports/*` |
| Traducciones | `tests/Feature/LocalizationTest.php` y `BilingualInterfaceTest.php` |
| Componentes de vista | `tests/Feature/Project/ViewComponentsTest.php` |
| Validación | los tests de cada formulario (tabla de arriba) y `tests/Feature/Project/ValidationAuditTest.php` |
