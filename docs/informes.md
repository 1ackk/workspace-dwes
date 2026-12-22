# WorkSpace · Informes en PDF

**Contador del proyecto:** 5 de 5 PDF, 3 de ellos complejos con datos reales.

| PDF | Tipo | Ruta | Quién |
|---|---|---|---|
| Factura | Sencillo | `GET invoices/{invoice}/pdf` (`invoices.pdf`) | `InvoicePolicy::view`: el dueño, el contable y el administrador |
| Ocupación por periodo | **Complejo** | `GET reports/occupancy` (formulario) y `GET reports/occupancy/pdf` | `reports.view`: el responsable (sus espacios), el contable y el administrador (todos) |
| Confirmación de reserva | Sencillo | `GET my-bookings/{booking}/pdf` (`my-bookings.pdf`) | `BookingPolicy::view`, y solo si está confirmada o completada |
| Incidencias por periodo | **Complejo** | `GET reports/incidents` y `GET reports/incidents/pdf` | `reports.view` y `IncidentPolicy::viewAny`: el responsable (sus espacios) y el administrador (todos) |
| Resumen de espacios | **Complejo** | `GET reports/summary` y `GET reports/summary/pdf` | Los mismos que el de incidencias |

## Librería

[barryvdh/laravel-dompdf](https://github.com/barryvdh/laravel-dompdf) (`^3.1`), que integra dompdf con Laravel:
una vista Blade se convierte en PDF con `Pdf::loadView($vista, $datos)` y se devuelve con `->download($nombre)`
(se descarga) o `->stream($nombre)` (se abre en el navegador). No hace falta publicar su configuración.

Límites de dompdf que condicionan las vistas:

- **No ejecuta JavaScript ni procesa Tailwind**: las vistas PDF (`resources/views/pdf/`) llevan su propio CSS en
  `<style>`, sencillo, y maquetan con tablas (no entiende bien `flex` ni `grid`).
- **Fuente:** `DejaVu Sans`, que viene con dompdf y tiene acentos, ñ y el símbolo €.
- Las vistas PDF **no usan el layout** de la aplicación (`layouts::app`): son documentos HTML completos.

## Factura (PDF sencillo)

Botón "Descargar PDF" en el detalle de la factura (`invoices/{invoice}`). Descarga
`factura-fac-2026-000123.pdf` (el número, pasado por `Str::slug`).

- **Mismos datos y misma autorización que el detalle:** `InvoiceController::show` y `::pdf` comparten
  `invoiceData()` (saldo con `Invoice::balanceQuery()`, vencida con el scope `overdueInvoices` y las relaciones
  `user`, `bookings.resources` y `payments`). Los dos llaman a `Gate::authorize('view', $invoice)`. Así el PDF no
  puede enseñar nada que la página no enseñe.
- **Contenido:** cabecera con el nombre de la aplicación y el número; cliente (nombre y correo), periodo,
  vencimiento y estado (con "Vencida" si toca); tabla de reservas (fecha, recursos, estado, total); y el resumen
  con importe, pagado (pagos completados) y saldo pendiente.
- **Tests** (`tests/Feature/InvoiceShowTest.php`, bloque `pdf`): la respuesta es un PDF de verdad (cabecera
  `application/pdf`, empieza por `%PDF-`, se descarga con el nombre esperado), la vista lleva los datos, el
  detalle enlaza al PDF y la autorización es la misma (403 para otro usuario, recepción y responsable; login
  para un visitante).

## Ocupación por periodo (PDF complejo)

Formulario en `reports/occupancy` (enlazado desde las páginas de responsable, contabilidad y administración):
desde, hasta (incluido) y espacio opcional. Por defecto, el mes pasado. Envía por **GET** a
`reports/occupancy/pdf`, que descarga `ocupacion-2026-11-01-a-2026-11-30.pdf`. Es GET porque el informe no cambia
nada y el enlace se puede guardar.

**Datos reales con el cálculo de siempre.** `App\Services\Occupancy\OccupancyReport::build()` parte del scope
`Resource::occupancyByPeriod` del sprint 4 (el mismo que el comando `occupancy:report`; hay un test que comprueba
que dan lo mismo) y añade lo que necesita el documento:

- **Resumen:** horas reservadas, horas disponibles, ocupación global y número de reservas distintas.
- **Recursos más ocupados:** los 5 con más ocupación (los que no tienen reservas no entran), con barra.
- **Por espacio y recurso:** una sección por espacio con sus recursos (tipo, reservadas, disponibles, ocupación y
  barra), **subtotal** por espacio y **total** general. Los recursos inactivos salen marcados.
- **Desglose por día:** una fila por día del periodo con las horas reservadas y disponibles de todos los
  recursos. Cada franja cuenta solo por la parte que cae en ese día.
- **Maquetación de varias páginas:** cabecera y pie fijos en cada página (`position: fixed`), "Página N de M"
  (ver [Piezas comunes](#piezas-comunes-de-los-informes)), la cabecera de las tablas se repite al saltar de página
  (`thead { display: table-header-group; }`), las filas no se parten (`page-break-inside: avoid`) y el desglose
  por día empieza en página nueva.

Cuentan las reservas que ocupan la franja (`Booking::blocking`: pendientes con la retención vigente,
confirmadas y completadas); las canceladas y caducadas no.

**Quién y de qué.** La ruta exige `can:reports.view` (responsable, contable y administrador; usuario y recepción
reciben 403). `OccupancyReport::spacesFor($user)` limita los espacios: el administrador y el contable, todos; el
responsable, solo los suyos. Se aplica dos veces: en la consulta del informe y en la validación del espacio
elegido (`Rule::in` con esos ids), así que un responsable que mande el id de un espacio ajeno recibe el error "No
puedes consultar ese espacio." y, aunque se saltara la validación, el informe saldría vacío.

**Validación** (`App\Http\Requests\Reports\PeriodReportRequest`, común a los tres informes, mensajes en español): las dos fechas
obligatorias y reales (`date_format:Y-m-d`), el final no anterior al inicio y como mucho **92 días**
(`OccupancyReport::MAX_DAYS`, comprobado en `after()`), porque el desglose diario tiene una fila por día. Con un
error vuelve al formulario.

**Tests** (`tests/Feature/Reports/OccupancyReportTest.php`): totales, subtotales, ranking y desglose con datos
de reservas de verdad (incluidas una cancelada y una fuera del periodo, que no cuentan); el responsable solo
ve sus espacios; coincide con `occupancy:report`; el PDF es un PDF; la vista lleva cada bloque; validación y
accesos por rol.

## Confirmación de reserva (PDF sencillo)

Botón "Descargar confirmación (PDF)" en el detalle de la reserva. Descarga `reserva-12.pdf`: quién reserva, los
recursos con su espacio, ubicación, horario y precio, el total y hasta cuándo se puede cancelar.

- La genera `MyBookingController::pdf` con la misma autorización que el detalle (`BookingPolicy::view`).
- Solo existe si la reserva está confirmada o completada (`Booking::hasConfirmation()`); si no, vuelve al
  detalle con un mensaje.
- El límite de cancelación es el más estricto de sus franjas, la misma regla que `Booking::cancellable`.
- **Tests:** `tests/Feature/MyBookingPdfTest.php`.

## Incidencias por periodo (PDF complejo)

`App\Services\Incidents\IncidentReport::build()` reúne las incidencias **abiertas en el periodo**, con su
estado actual:

- **Resumen y barras por estado**, y tiempo medio de resolución (de `created_at` a `resolved_at`). Una
  incidencia cerrada sin pasar por "Resuelta" no tiene ese dato y no entra en la media.
- **Pendientes más antiguas:** las que siguen abiertas o en curso, también las anteriores al periodo. Salen 10
  como mucho y se indica el total.
- **Ranking** de recursos, tabla **por espacio y recurso** con subtotales y total, y el **detalle** de cada
  incidencia en página nueva.

`IncidentStats` es el recuento de un grupo: el mismo cálculo para el total, un espacio y un recurso.

## Resumen de espacios (PDF complejo)

`App\Services\Summary\SpaceSummary::build()` junta ocupación, ingresos e incidencias de cada espacio y los
compara con el **periodo anterior**, de los mismos días. Tiene una portada con los totales y una página por
espacio.

- **No repite cálculos:** usa `OccupancyReport` e `IncidentReport`.
- **Ingresos:** suma `precio_final` de las franjas confirmadas o completadas que empiezan en el periodo. No usa
  `bookings.total` porque una reserva puede tener recursos de otro responsable. Se suman céntimos enteros.
- **Facturado:** la parte de esos ingresos cuya reserva ya está en una factura.
- Una reserva con recursos de dos espacios cuenta en los dos, pero una sola vez en el total.

El contable no entra en estos dos informes: llevan incidencias, y su rol no las ve.

## Piezas comunes de los informes

- `Reports\ReportController`: el formulario (`reports/period.blade.php`) y la descarga. Cada informe solo dice su
  título, su servicio y su vista.
- `PeriodReportRequest`: periodo de 92 días como máximo y espacio permitido. Si algo falla, vuelve al formulario
  de ese informe.
- `pdf/partials/`: estilos, cabecera y pie, y la tabla de comparación.
- **"Página N de M"** se escribe con `page_text()` después de `render()`: dompdf no conoce `counter(pages)` y
  hasta el sprint 7 ponía "de 0".
- **Sin `float` en el pie fijo:** en dompdf descolocaba el contenido y un informe de 4 páginas salía en 20. Lo
  vigila un test que cuenta las páginas.

**Tests** en `tests/Feature/Reports/`: `IncidentReportTest`, `SummaryReportTest` y `ReportAccessTest` (formulario,
validación, acceso y número de páginas). `capturePdfData()` recupera los datos reales con los que se pinta el PDF.
