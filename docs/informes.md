# WorkSpace · Informes en PDF

**Contador del sprint 6:** 1 de 2 PDF (el sencillo). El complejo, de ocupación por periodo, va en la parte 5.

| PDF | Tipo | Ruta | Quién |
|---|---|---|---|
| Factura | Sencillo | `GET invoices/{invoice}/pdf` (`invoices.pdf`) | `InvoicePolicy::view`: el dueño, el contable y el administrador |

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
