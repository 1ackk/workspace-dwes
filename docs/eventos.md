# WorkSpace · Eventos, listeners, jobs, colas y correos

Plan del sprint 5 para los mínimos M7 (5 eventos con 5 listeners), M8 (5 jobs, 3 en cola) y M9
(5 correos). Cada evento tiene un listener que no hace el trabajo: despacha un job, y el job envía el
correo.

## Tabla del sprint

| Estado | Evento | Lo lanza | Listener | Job | ¿Cola? | Correo |
|---|---|---|---|---|---|---|
| **Hecho** | `BookingConfirmed` | `BookingService::confirm()`, desde la web (pago simulado) | `SendBookingConfirmedMail` | `SendBookingConfirmedMailJob` | Sí, `mail` | `BookingConfirmedMail` |
| **Hecho** | `BookingCancelled` | `BookingService::cancel()`, desde la web | `SendBookingCancelledMail` | `SendBookingCancelledMailJob` | Sí, `mail` | `BookingCancelledMail` |
| **Hecho** | `InvoiceOverdue` | `ReminderService::remindOverdue()`, desde `invoices:send-overdue-reminders` (diario, 09:00) | `SendInvoiceOverdueMail` | `SendInvoiceOverdueMailJob` | Sí, `mail` | `InvoiceOverdueMail` |
| **Hecho** | `BookingExpired` | `BookingService::releaseUnpaid()`, desde `bookings:release-unpaid` (cada minuto) | `SendBookingExpiredMail` | `SendBookingExpiredMailJob` | No | `BookingExpiredMail` |
| **Hecho** | `BookingStartingSoon` | `ReminderService::remindUpcoming()`, desde `bookings:remind-upcoming` (cada hora) | `SendBookingReminderMail` | `SendBookingReminderMailJob` | No | `BookingReminderMail` |

Total: 5 eventos, 5 listeners, 5 jobs (3 en cola: confirmada, cancelada y factura vencida) y 5 correos.

**Ampliación A2 (Telegram), aparte del núcleo:** `BookingConfirmed` tiene un segundo listener,
`SendBookingConfirmedTelegram`, que despacha `SendBookingConfirmedTelegramJob` (en cola `mail`) si el
titular tiene Telegram activado. Con él hay 6 listeners y 6 jobs, pero el mínimo M7/M8 se cuenta con
los 5 del núcleo. No añade ningún evento. Ver [telegram.md](telegram.md).

Por qué cada uno va o no a la cola:

- **Confirmada y cancelada (en cola).** Nacen de una petición web con un usuario esperando: un servidor
  de correo lento o caído no debe retrasar ni romper la respuesta, y la cola reintenta sola.
- **Factura vencida (en cola).** Es un envío masivo de un golpe: cada correo se reintenta por separado
  y un fallo no corta el resto.
- **Caducada (síncrona).** La lanza el programador, sin nadie esperando, y son pocas por minuto (una
  por retención abandonada). El comando, protegido por `withoutOverlapping`, puede decir en su salida
  cuántos avisos ha enviado.
- **Recordatorio (síncrono).** Solo tiene sentido antes de que empiece la reserva: en cola, con el
  worker parado, llegaría tarde. En síncrono sale en la misma ejecución que lo marca
  (`bookings.reminder_sent_at`), y el comando dice en su salida cuántos ha enviado. La marca se pone
  antes de enviar, para que dos ejecuciones no lo repitan. Si el transporte falla, el error se
  registra y la reserva queda sin entregar (`reminder_delivered_at` nulo), así que se **reenvía de
  forma controlada** en una ejecución posterior (ver "Recordatorios" más abajo).

Con los dos comandos de recordatorio e `invoices:generate` (facturación, ver
[facturacion.md](facturacion.md)) el proyecto tiene **7 de los 7 comandos de M6**, y 3 de ellos se
lanzan también desde la aplicación: `bookings:release-unpaid` y `bookings:complete-past` desde el panel
de mantenimiento e `invoices:generate` desde el panel de contabilidad. El inventario completo está en
[comandos.md](comandos.md).

## El flujo de una reserva confirmada

1. El dueño pulsa **Pagar (simulado)** en el detalle de su reserva pendiente
   (`POST my-bookings/{booking}/confirm`, protegido con `can:confirm,booking`).
2. `BookingService::confirm()` la pasa a `confirmed` con un UPDATE condicional y lanza
   `BookingConfirmed`. **`confirm` es el punto de enganche de una pasarela real (A3):** cuando el cobro
   se confirme, la pasarela llamará a este mismo método.
3. `BookingConfirmed` implementa `ShouldDispatchAfterCommit`: dentro de una transacción espera al commit
   y, si hay rollback, se descarta.
4. El listener `SendBookingConfirmedMail` (síncrono, descubierto solo por el tipo de su `handle()`)
   despacha `SendBookingConfirmedMailJob`.
5. El job va a la cola `mail` con `afterCommit()` (segunda garantía), `$tries = 3`,
   `$backoff = [10, 60]` y `$deleteWhenMissingModels`. Al ejecutarse vuelve a leer la reserva: si ya no
   está confirmada (se canceló entre medias) no envía nada. Si agota los intentos, `failed()` lo
   anota en el log y Laravel lo guarda en `failed_jobs`.
6. El worker procesa el job y envía `BookingConfirmedMail` (Markdown, en español): nombre del usuario,
   fecha, recursos con su espacio y franja, precio de cada línea y total. Sin correo, teléfono ni
   datos de pago.

### Por qué "después del commit"

Si el job llegara a la cola antes del commit, un worker rápido podría leer la reserva todavía
pendiente (o una confirmación que al final se revierte) y el correo diría algo falso. Por eso el evento
espera al commit y el job también. Lo prueban `BookingConfirmationTest` ("after commit") y el test de
concurrencia de dos confirmaciones simultáneas, que comprueba que se encola un solo job.

## Cancelación y caducidad

Siguen el mismo patrón que la confirmación: evento con `ShouldDispatchAfterCommit`, listener que solo
delega, job con `afterCommit()`, `$tries`, `$backoff` y `failed()`, y correo Markdown en español. Los
tres correos comparten el resumen de la reserva (recursos con su espacio, franjas, precios y total) en
el partial `resources/views/mail/bookings/_summary.blade.php`, incluido con `@include`. Es un partial y
no un componente porque en Markdown la sangría importa y la tabla se rompería dentro de un componente.

**`BookingCancelled` (en cola).** `BookingService::cancel` lo lanza dentro de su transacción, justo
después de guardar la cancelación: si `cancel` lanza `BookingNotCancellableException` (fuera de plazo,
ya cancelada, caducada o completada) no se llega a lanzar, y si la transacción se revierte se descarta.
El job solo envía si la reserva sigue cancelada y su titular existe.

**`BookingExpired` (síncrono).** `BookingService::releaseUnpaid` lo lanza por cada reserva que su
UPDATE condicional cambió de verdad (`moveEach` devuelve esos ids, no los de las candidatas). Por eso:

- Una pendiente que se confirmó entre la lectura y el UPDATE no se notifica.
- La segunda ejecución no cambia nada y no notifica nada.
- `--dry-run` solo cuenta (`countUnpaid`) y no lanza eventos.

El listener ejecuta el job con `dispatchSync`, dentro del propio comando. El job implementa
`ShouldQueue` para que Laravel lo pase por su conexión `sync`, que respeta `afterCommit()` y llama a
`failed()` si el envío falla; **en síncrono no hay reintentos**: `$tries` y `$backoff` se mantienen por
coherencia con los otros jobs, pero Laravel lo ejecuta una sola vez.

**Un fallo al avisar no corta el lote.** El cambio de estado ya está guardado cuando se notifica, así
que `releaseUnpaid` envuelve cada aviso en un `try/catch` que lo registra con `report()` y sigue con
la siguiente reserva. Un titular borrado lógicamente ni siquiera llega a fallar: `$booking->user` es
`null` y el job no envía nada.

**Liberar y confirmar a la vez** no tiene prueba en MySQL a propósito: las dos condiciones se excluyen
(liberar exige `expires_at < ahora`; confirmar, `expires_at > ahora`), así que solo podrían ganar las
dos con relojes distintos en cada proceso, un instante que no se puede provocar de forma fiable. El
caso que sí importa, una reserva que cambia entre la lectura y el UPDATE, se prueba de forma
determinista en SQLite (`BookingExpiredNotificationTest`, con `DB::listen`).

## Recordatorios: reserva próxima y factura vencida

La lógica está en `App\Services\Reminders\ReminderService` (no en `BookingService`), y los comandos
solo la llaman y escriben el resultado. Los dos métodos siguen el esquema de `releaseUnpaid`: leer los
ids de las candidatas, marcar cada una con un UPDATE que repite la regla completa (incluido "todavía
sin marcar") y lanzar el evento **solo por las filas que ese UPDATE cambió**. Si otra ejecución marca
la fila entre la lectura y el UPDATE, el aviso sale una sola vez. Un fallo al avisar de una fila se
registra con `report()` y no impide avisar a las demás. Con `--dry-run` solo se cuenta.

**`BookingStartingSoon` (síncrono), `bookings:remind-upcoming [--hours=24] [--dry-run]`.**

- Reservas `confirmed`, no borradas, con `reminder_sent_at` nulo, cuya **primera franja** empieza en
  `(ahora, ahora + horas]`: alguna franja en la ventana y ninguna ya empezada. Una que empieza justo
  ahora no entra; una que empieza justo en `ahora + horas`, sí.
- `--hours` es un entero de 1 a 168; fuera de rango, error y código 1.
- El job envía solo si la reserva sigue confirmada y su titular existe. El correo dice cuántas horas
  faltan (redondeando hacia arriba: a 30 minutos dice "1 hora") y lleva el resumen común.

**Estado de entrega y reenvío controlado.** Cada reserva guarda tres datos del recordatorio:

| Columna | Qué significa |
|---|---|
| `reminder_sent_at` | Cuándo se intentó por última vez (se pone antes de enviar) |
| `reminder_delivered_at` | Cuándo salió de verdad el correo; nulo si el transporte falló |
| `reminder_attempts` | Cuántas veces se ha intentado |

El job pone `reminder_delivered_at` justo después de `Mail::send()`. Si el envío lanza una excepción,
esa marca se queda nula. La regla de candidatas de `remindUpcoming` incluye entonces, además de las
nunca intentadas, las que cumplen **todo** esto:

- `reminder_delivered_at` nulo (no se entregó).
- Menos de `ReminderService::MAX_REMINDER_ATTEMPTS` intentos (3: el primero y dos reenvíos).
- El último intento fue hace más de `ReminderService::RETRY_AFTER_MINUTES` (30 minutos). Como el
  comando se programa cada hora, el reenvío sale en la ejecución siguiente.
- La reserva **no ha empezado** (la misma condición de la ventana): solo se reenvía mientras el
  recordatorio sigue vigente.

El UPDATE que marca repite esa regla y suma un intento (`reminder_attempts + 1`), así que dos
ejecuciones simultáneas siguen sin enviar el mismo reenvío dos veces. `--dry-run` cuenta también los
reenvíos pendientes. La migración que añade las dos columnas da por entregados los recordatorios
anteriores a ella, para no reenviarlos todos de golpe. Un titular borrado lógicamente no recibe nada
(no hay a quién enviar), y su reserva deja de intentarse al llegar al máximo.

**`InvoiceOverdue` (en cola `mail`), `invoices:send-overdue-reminders [--every-days=7] [--as-of=AAAA-MM-DD] [--dry-run]`.**

- Parte del scope `overdueInvoices($asOf)` (pendientes, vencidas antes de la fecha y con saldo) y le
  encadena una condición, sin crear un scope nuevo: `last_reminded_at` nulo o anterior a ahora − N
  días. Justo a los N días todavía no se repite.
- Marca solo `invoices.last_reminded_at`, con `toBase()->update()`: ni el estado, ni el importe, ni
  `updated_at` cambian.
- `--every-days` es un entero de 1 a 90 y `--as-of` usa el formato estricto de `ParsesDays`.
- El evento lleva la fecha de referencia. Al ejecutarse, el job vuelve a preguntar al scope con esa
  fecha: si la factura se pagó entre medias no envía nada, y si no, usa el saldo de ese momento.
  Tampoco envía si el titular está borrado lógicamente. El correo lleva el número, el vencimiento,
  los días de retraso (como `invoices:list-overdue`) y el saldo pendiente.

## Configuración

| Variable | `.env.example` | Tests (`phpunit.xml`) |
|---|---|---|
| `QUEUE_CONNECTION` | `database` (tabla `jobs`, ya migrada) | `sync`: el job se ejecuta en el momento |
| `MAIL_MAILER` | `log`: el correo se escribe en el log | `array`: se guarda en memoria |

El test de flujo completo cambia la cola a `database` solo para él y procesa el job con
`queue:work --stop-when-empty`.

## Arrancar el worker y el programador

En desarrollo, una terminal para cada uno:

```bash
php artisan queue:work --queue=mail,default
```

```bash
php artisan schedule:work
```

`--queue=mail,default` atiende primero la cola `mail` y después la `default`. Tras cambiar el código
de un job hay que reiniciar el worker (`php artisan queue:restart`), porque mantiene el código cargado.
Los jobs fallidos se ven con `php artisan queue:failed` y se reintentan con `php artisan queue:retry all`.

## Dónde ver los correos

Con `MAIL_MAILER=log`, cada correo se escribe completo (cabeceras y HTML) al final de
`storage/logs/laravel.log`. No sale ningún correo real.

## Límites conocidos

Lo que este sprint no cubre (por ejemplo, la cancelación desde la web, el pago real o Telegram contra un bot de
verdad) está en el apartado "Límites conocidos" del [README](../README.md#límites-conocidos).
