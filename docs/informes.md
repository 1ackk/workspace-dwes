# WorkSpace · Informes en PDF

**Contador del sprint 6:** 2 de 2 PDF: uno sencillo (factura) y uno complejo con datos reales (ocupación por periodo).

| PDF | Tipo | Ruta | Quién |
|---|---|---|---|
| Factura | Sencillo | `GET invoices/{invoice}/pdf` (`invoices.pdf`) | `InvoicePolicy::view`: el dueño, el contable y el administrador |
| Ocupación por periodo | **Complejo** | `GET reports/occupancy` (formulario) y `GET reports/occupancy/pdf` | `reports.view`: el responsable (sus espacios), el contable y el administrador (todos) |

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
  con `counter(page)` y `counter(pages)`, la cabecera de las tablas se repite al saltar de página
  (`thead { display: table-header-group; }`), las filas no se parten (`page-break-inside: avoid`) y el desglose
  por día empieza en página nueva.

Cuentan las reservas que ocupan la franja (`Booking::blocking`: pendientes con la retención vigente,
confirmadas y completadas); las canceladas y caducadas no.

**Quién y de qué.** La ruta exige `can:reports.view` (responsable, contable y administrador; usuario y recepción
reciben 403). `OccupancyReport::spacesFor($user)` limita los espacios: el administrador y el contable, todos; el
responsable, solo los suyos. Se aplica dos veces: en la consulta del informe y en la validación del espacio
elegido (`Rule::in` con esos ids), así que un responsable que mande el id de un espacio ajeno recibe el error "No
puedes consultar ese espacio." y, aunque se saltara la validación, el informe saldría vacío.

**Validación** (`App\Http\Requests\Reports\OccupancyReportRequest`, mensajes en español): las dos fechas
obligatorias y reales (`date_format:Y-m-d`), el final no anterior al inicio y como mucho **92 días**
(`OccupancyReport::MAX_DAYS`, comprobado en `after()`), porque el desglose diario tiene una fila por día. Con un
error vuelve al formulario.

**Tests** (`tests/Feature/Reports/OccupancyReportTest.php`): totales, subtotales, ranking y desglose con datos
de reservas de verdad (incluidas una cancelada y una fuera del periodo, que no cuentan); el responsable solo
ve sus espacios; coincide con `occupancy:report`; el PDF es un PDF; la vista lleva cada bloque; validación y
accesos por rol.
