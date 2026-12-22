# WorkSpace · Componentes Livewire

**Contador del proyecto (mínimo M10):** 7 de 7 clases Livewire, 5 de 5 CRUD.

| Clase | Tipo | Ruta | Sprint |
|---|---|---|---|
| `App\Livewire\BookingCalendar` | No CRUD (pantalla de reserva) | `GET calendar` (`calendar`) | 5 |
| `App\Livewire\MyBookings` | No CRUD (listado y cancelación) | `GET my-bookings` (`my-bookings.index`) | 6 |
| `App\Livewire\ManageSpaces` | **CRUD** de espacios | `GET manager/spaces` (`manager.spaces.index`) | 6 |
| `App\Livewire\ManageIncidents` | **CRUD** de incidencias | `GET incidents` (`incidents.index`) | 6 |
| `App\Livewire\ManageResources` | **CRUD** de recursos | `GET manager/resources` (`manager.resources.index`) | 7 |
| `App\Livewire\ManageUsers` | **CRUD** de usuarios y roles | `GET users` (`users.index`) | 7 |
| `App\Livewire\ManageBookings` | **CRUD** de reservas | `GET bookings` (`bookings.index`) | 7 |

Formato: componentes **de clase** (`app/Livewire/*.php` con su vista en `resources/views/livewire/`),
el más fácil de localizar y de probar con `Livewire::test()`. Livewire 4 los pinta dentro de
`layouts::app`, el layout de siempre, sin configuración extra.

## BookingCalendar

La pantalla donde se ve el flujo entero del sprint 5: elegir recurso y día, ver la rejilla de franjas
de 30 minutos, elegir un tramo, ver el precio, **reservar** (reserva pendiente con retención) y
**pagar** de forma simulada (se confirma, se lanza `BookingConfirmed` y sale el correo).

- **Acceso:** `Route::livewire('calendar', …)` en la zona privada con `can:create,Booking`
  (`BookingPolicy::create`, permiso `bookings.create`): usuario, recepción y administrador. El
  responsable y el contable reciben 403; un visitante va al login. Enlace "Reservar" en el menú y en el
  panel, solo para quien puede reservar.
- **Selectores:** recurso (solo los activos, con su espacio: "Planta Baja · Sala 1") y día (por
  defecto, mañana; un día pasado da error de validación). Son los componentes `x-form.select` y
  `x-form.date` con `wire:model.live`. Cambiar de recurso o de día borra la selección.
- **Rejilla:** una celda por bloque de 30 minutos desde la apertura hasta el cierre del espacio, con su
  estado en texto ("Libre", "Ocupada", "Pasada", "Elegida"), color y `aria-label` ("10:00–10:30,
  Libre"). Las celdas son `<button>`: se usan con el teclado, y las que no se pueden elegir están
  `disabled`.
- **Elegir un tramo:** primer clic, inicio; segundo clic, final (incluido). Si el segundo es anterior
  al primero se intercambian; dos clics en la misma celda son 30 minutos. Si el tramo cruza una celda
  ocupada o pasada se rechaza con un mensaje y no queda a medias. Un tercer clic empieza otra selección.
- **Precio:** vista previa con `PriceCalculator::priceSlot()`, el mismo cálculo que el servicio
  (recargos incluidos). Es orientativa: el precio que se guarda lo vuelve a calcular el servicio.
- **Reservar:** `BookingService::createPending()` con un único `Slot`. Si el servicio rechaza (otro
  usuario se adelantó, fuera de horario, pasada…), se muestra su mensaje y la rejilla se refresca, sin
  error 500.
- **Pagar (simulado):** recarga la reserva, `Gate::authorize('confirm', $booking)` y
  `BookingService::confirm()`. Si va bien, mensaje con enlace al detalle en Mis reservas; el correo lo
  envía el evento `BookingConfirmed` (ver [eventos.md](eventos.md)). Si la retención caducó, mensaje
  claro y rejilla refrescada.
- **Descartar:** oculta el panel y deja que la retención caduque sola (como mucho 15 minutos). No
  cancela la reserva: `cancel()` exige la antelación del espacio (una reserva para dentro de pocas
  horas no se podría descartar) y enviaría el correo "Reserva cancelada" de algo que nunca se pagó.
- **Caducidad en pantalla:** mientras hay una retención, `wire:poll.15s="checkHold"` comprueba cada 15
  segundos si ha caducado y, si es así, lo avisa y vuelve a la rejilla.

## MyBookings

"Mis reservas": el listado de las reservas del usuario con sesión. Hasta el sprint 5 era
`MyBookingController::index` con `FilterMyBookingsRequest`; en el sprint 6 pasa a Livewire y esas dos
piezas desaparecen (el detalle y el pago simulado siguen en `MyBookingController`).

- **Acceso:** `Route::livewire('my-bookings', …)` en la zona privada (`auth`). Cualquier usuario con
  sesión ve **solo sus** reservas: la consulta parte siempre de `auth()->user()->bookings()`, así que
  no hay id que manipular. Un visitante va al login. El nombre de la ruta no cambia
  (`my-bookings.index`), así que los enlaces del menú y del detalle siguen igual.
- **Filtros en vivo:** desde, hasta (los dos incluidos) y estado, con `wire:model.live`. No hay botón
  "Filtrar": el listado se recalcula al cambiar un filtro y vuelve a la página 1. "Quitar filtros"
  (`clearFilters()`) solo aparece si hay alguno puesto.
- **Filtros en la URL:** `#[Url]` en `from`, `to` y `status`. Un enlace con `?from=2026-12-05` abre
  la página ya filtrada, y el botón "atrás" del navegador funciona.
- **Paginación:** `WithPagination`, 10 por página (`MyBookings::PER_PAGE`), sin recargar la página.
- **Validación y errores:** las reglas de antes (`from` y `to` fechas `Y-m-d` reales; `to` no anterior a
  `from`) más `status`, que tiene que ser un estado de `BookingStatus`. Los mensajes, en español, salen
  debajo de su campo (`x-form.date` y `x-form.select` ya pintan `@error`). Un filtro no válido **no se
  aplica** y el listado sigue con los demás: no hay excepción ni error 500, tampoco si el filtro malo
  llega en la URL. Si "desde" no es una fecha válida, "hasta" no se compara con él (daría un error
  engañoso). Se valida con `validateFilters()`, que deja los errores en la bolsa de errores sin lanzar
  la excepción, porque un filtro no es un formulario que se envía.
- **Estados de carga:** mientras Livewire pide el listado nuevo aparece "Cargando…"
  (`wire:loading.delay`, con `role="status"` para los lectores de pantalla) y el listado anterior se
  atenúa (`wire:loading.class.delay="opacity-50"`). El `.delay` evita el parpadeo cuando la respuesta
  es rápida.
- **Cancelar (sprint 7):** `cancelBooking()` busca la reserva entre las del usuario (404 si no es suya), autoriza con
  `BookingPolicy::cancel` y llama a `BookingService::cancel`. El botón solo sale en las que están a tiempo
  (`cancellableIds()`, una consulta por página).
- **Listado vacío:** "No hay reservas que mostrar." sin filtros y "No hay reservas que cumplan el
  filtro." con filtros.
- **Rendimiento:** el listado es una propiedad calculada (`#[Computed]`) que carga `resources` de una
  vez (sin N+1; lo comprueba un test con `Model::preventLazyLoading()`).

## ManageSpaces (CRUD de espacios)

Listar, crear, editar y borrar espacios en una sola pantalla, sin recargar. Sustituye a
`Manager\SpaceController`, `UpdateSpaceRequest` y las vistas `manager/spaces/*`, que desaparecen.

- **Acceso:** `Route::livewire('spaces', …)` dentro del grupo `manager` (responsable o administrador) con
  `can:viewManagement,Space`. Recepción, usuario y contable reciben 403; un visitante va al login.
- **Listado:** los espacios que el usuario puede gestionar (`User::manageableSpaces()`: el administrador,
  todos; el responsable, los suyos), con horario, responsable y número de recursos. Carga `manager` y
  `withCount('resources')` de una vez (sin N+1).

| Acción | Quién (SpacePolicy) | Qué comprueba además |
|---|---|---|
| `create()` (abrir el alta) y `save()` sin `editingId` | `create`: solo el administrador | Toda la validación, incluidos horario y responsable |
| `edit($id)` y `save()` con `editingId` | `update`: el administrador, cualquiera; el responsable, los suyos | Se busca el espacio entre los gestionables (404 si no está) |
| `delete($id)` | `delete`: solo el administrador | Que no tenga recursos (si los tiene, mensaje y no se borra) |

- **Autorización en cada acción**, no solo en la ruta ni al abrir el formulario: `save()` vuelve a
  cargar el espacio y vuelve a llamar a `Gate::authorize()`. Si al responsable le quitan el espacio
  entre abrir y guardar, recibe un 404 y no se cambia nada.
- **`#[Locked]`** en `editingId` y `showForm`: el navegador no puede apuntar el formulario a otro espacio.
- **Validación** con mensajes en español (las reglas de la antigua `UpdateSpaceRequest`, más las del
  alta):
  - nombre obligatorio, máximo 255 y único (ignorando el propio espacio al editar);
  - descripción opcional, máximo 2000; ubicación obligatoria, máximo 255;
  - antelación de cancelación: entero entre 0 y 65535 horas;
  - **solo al crear:** apertura y cierre en punto o y media (las reservas van en bloques de 30
    minutos), el cierre posterior a la apertura, y un responsable que tenga el rol de responsable de
    espacio.
  Cada campo se valida al salir de él (`wire:model.blur` + `updated()` con `validateOnly`), y todo otra
  vez al guardar.
- **Lo que no se edita:** el horario y el responsable solo se eligen al crear. Cambiar el horario
  podría dejar fuera de horario reservas que ya existen (la misma decisión que en el sprint 3).
- **Borrar:** pide confirmación (`wire:confirm`). La base de datos no deja borrar un espacio con
  recursos (`restrictOnDelete`), así que el componente lo comprueba antes y da un mensaje ("tiene 2
  recursos. Bórralos o muévelos antes.") en vez de un error 500.
- **Estados de carga y mensajes:** el botón de guardar se desactiva y dice "Guardando…" mientras dura
  la petición (`wire:loading` con `wire:target="save"`). Los avisos van con `role="status"` y los
  problemas con `role="alert"`.

## ManageIncidents (CRUD de incidencias)

Listar, abrir, gestionar y borrar incidencias en una pantalla. El detalle sigue siendo
`IncidentController::show` (`incidents/{incident}`), enlazado desde el título.

- **Acceso:** `Route::livewire('incidents', …)` con `can:create,Incident`: usuario, recepción, responsable y
  administrador. El contable recibe 403. Enlace "Incidencias" en el menú para quien puede entrar.
- **Listado:** las mismas reglas que `IncidentPolicy::view`, escritas como consulta (`visibleIncidents()`):
  administrador y recepción, todas; responsable, las suyas y las de los recursos de sus espacios; el resto,
  solo las suyas. Filtro por estado en la URL (`#[Url]`), 10 por página, sin N+1
  (`with(['resource.space', 'user'])`).

| Acción | Quién (IncidentPolicy) | Qué comprueba además |
|---|---|---|
| `create()` y `save()` sin `editingId` | `create`: todos menos el contable | Recurso activo, título (5-255) y descripción (10-5000). El autor es el usuario con sesión y el estado, "Abierta": no llegan del navegador |
| `edit($id)` y `save()` con `editingId` | `update`: administrador, todas; responsable, las de sus recursos | Título, descripción y estado. El cambio de estado tiene que ser válido (`IncidentStatus::canMoveTo()`) |
| `delete($id)` | `delete`: administrador, todas; autor, las suyas | El autor solo mientras está **abierta** ("Retirar"); el administrador, siempre ("Borrar") |

- **Estados:** Abierta → En curso, Resuelta o Cerrada; En curso → Abierta, Resuelta o Cerrada; Resuelta →
  En curso o Cerrada; Cerrada es final. El formulario solo ofrece el estado actual y los siguientes, y
  `save()` lo vuelve a comprobar (el navegador puede mandar cualquier valor). `resolved_at` se pone al
  pasar a Resuelta, se mantiene al cerrar y se quita si vuelve a En curso o Abierta.
- **El recurso no se cambia** después de abrir la incidencia.
- **Editor (A7) y adjuntos (A8):** ver [ampliaciones-sprint-7.md](ampliaciones-sprint-7.md).
- **Seguridad:** igual que en `ManageSpaces`: `#[Locked]` en `editingId`, la incidencia se busca entre las
  visibles (404 si no) y se autoriza en cada acción, también al guardar.
- **Validación en vivo** (`wire:model.blur`), estado de carga al guardar y al filtrar, y `wire:confirm` al
  borrar.

## ManageResources (CRUD de recursos)

Sustituye a `Manager\ResourceController`, `StoreResourceRequest`, `UpdateResourceRequest` y las vistas
`manager/resources/*`. La importación y exportación en hoja de cálculo (A1) sigue en su controlador.

- **Acceso:** grupo `manager` con `can:viewAny,Resource`. El responsable trabaja con los recursos de sus
  espacios; el administrador, con todos. Filtros por texto y por espacio, en la URL.
- **Crear y editar:** `ResourcePolicy::create` y `update` se comprueban al abrir y al guardar. Al formulario
  se suman la descripción y la casilla "disponible para reservar" (`active`), que antes no se podían cambiar.
- **Borrar:** solo el administrador, y solo si no tiene reservas ni incidencias. Si las tiene, el mensaje
  propone desactivarlo: así deja de ofrecerse sin perder la historia.

## ManageUsers (CRUD de usuarios y roles)

- **Acceso:** `can:users.view-any`. Recepción **consulta**; crear, editar, dar de baja y recuperar exigen
  `users.manage` (administrador), comprobado en cada acción.
- **Alta y edición:** nombre, correo único, rol (uno de los cinco), idioma y contraseña. Al editar, la
  contraseña es opcional: vacía no la cambia.
- **Baja:** borrado lógico (`SoftDeletes`), que se puede deshacer con "Recuperar" en el filtro de bajas.
- **Lo que no deja hacer:** cambiarse el rol o darse de baja a uno mismo, quitar el rol o dar de baja a un
  responsable con espacios, y dar de baja a alguien con reservas próximas.

## ManageBookings (CRUD de reservas)

La gestión de reservas del mostrador. Es el único formulario con **varias franjas**: una reserva puede
incluir varios recursos u horas distintas (la relación n:n con `precio_final` en la pivote).

- **Acceso:** `can:viewAny,Booking`. Recepción y administrador ven todas; el responsable, solo las que
  incluyen algún recurso de sus espacios (`visibleBookings()`, las reglas de `BookingPolicy::view` como
  consulta), y sin botones de cambio.
- **Filtros en la URL:** nombre o correo, día, estado y "solo de hoy en adelante" (marcado por defecto).

| Acción | Quién (`BookingPolicy`) | Cuándo (`BookingService`) |
|---|---|---|
| Crear para un usuario | `bookings.create` y `bookings.update`: recepción y administrador | `createPending`: queda **pendiente de pago**; la paga su dueño desde "Mis reservas" en 15 minutos |
| Cambiar recursos y horario | `update`: recepción y administrador | `reschedule`: mientras se podría cancelar y no esté facturada |
| Cancelar | `cancel` | `cancel`: con la antelación del espacio; avisa por correo |
| Borrar del listado | `delete`: administrador | `delete`: solo canceladas o caducadas, y sin factura |

- **El componente no decide el "cuándo"**: llama al servicio y muestra el mensaje de su excepción. Los
  botones se pintan según `cancellableIds()`, una sola consulta para toda la página.
- **Validación de cada línea** con reglas `lines.*.campo`. La propiedad se llama `$lines` y no `$slots`
  porque Livewire ya usa ese nombre por dentro.
- **Precio orientativo** mientras se rellena, con el mismo `PriceCalculator` que usará el servicio.
- **Límite conocido:** cambiar una reserva no envía correo (los eventos del proyecto son cinco); la pantalla
  lo dice para que se avise al usuario.

## Piezas comunes de los CRUD

- `App\Livewire\Concerns\WithCurrentUser`: el usuario con sesión, tipado, o 403.
- `x-form.textarea`, `x-form.input`, `x-form.select`, `x-form.date` y `x-form.checkbox`: etiqueta, campo y
  su error.

## Reparto entre componente y servicios

El componente es fino: guarda lo que ha elegido el usuario y llama a los servicios.

| Qué | Dónde |
|---|---|
| Celdas y su estado | `App\Services\Booking\AvailabilityGrid` (con `GridCell` y el enum `CellState`) |
| Precio | `App\Services\Pricing\PriceCalculator` |
| Crear y confirmar la reserva, con todas sus reglas | `App\Services\Booking\BookingService` |
| Quién puede reservar y pagar | `BookingPolicy` (`create` y `confirm`) |

`AvailabilityGrid` hace como mucho **dos consultas**, haya las reservas que haya: el espacio del
recurso (si no venía cargado) y las franjas del recurso que solapan el día, filtradas con
`Booking::blocking()`, la misma regla que el scope `available` (una pendiente con la retención vencida
no ocupa). Una celda es "pasada" si empieza ahora o antes, la misma regla con la que `createPending`
rechaza una franja en el pasado. El tamaño de la celda es `BookingService::BLOCK_MINUTES`. No crea
ningún scope: siguen siendo 7.

## Seguridad

Las propiedades públicas de un componente Livewire viajan al navegador y el cliente puede cambiarlas.
Por eso:

- **`#[Locked]`** en `pendingBookingId` y `confirmedBookingId`: si el cliente intenta cambiarlos,
  Livewire lanza `CannotUpdateLockedPropertyException`.
- **Se recarga y se reautoriza en cada acción:** `pay()` vuelve a leer la reserva de la base de datos
  y llama a `Gate::authorize('confirm', …)`; `reserve()` llama a `Gate::authorize('create', …)`. Una
  reserva que no es del usuario da 403.
- **Validación** de `resourceId` (recurso activo que existe), `day` (fecha `Y-m-d` real, de hoy en
  adelante) y las horas elegidas (`H:i`), con mensajes en español. Una fecha o una hora manipulada no
  rompe la pantalla: se comprueba antes de convertirla.
- **El servicio no se fía de la pantalla:** `createPending()` vuelve a comprobar la rejilla de 30
  minutos, el horario, el pasado y la disponibilidad bajo bloqueo, y calcula el precio. El precio
  mostrado nunca se guarda.
- Los errores de negocio (`BookingException`) se muestran como mensajes, no como excepciones.

## Límites conocidos

- **Una reserva por pantalla y un solo recurso:** el servicio admite reservas multirrecurso, pero esta
  pantalla crea una reserva con una sola franja.
- **Descartar no libera al momento:** la franja queda ocupada hasta que acaba la retención. Liberarla
  ya pediría un método nuevo del servicio que no lanzara el correo de caducidad.
- **La rejilla no se actualiza sola** con las reservas de otros usuarios mientras se mira: se refresca
  al cambiar de recurso o de día y después de cada acción. Si otro usuario se adelanta, el servicio lo
  detecta al reservar.
- **Solo un día cada vez**, sin vista semanal.

## Estilos

Las clases de Tailwind nuevas están en las vistas Blade, que Tailwind 4 recorre solo. Tras cambiar una
vista hay que recompilar los estilos con `npm run build` (o tener `npm run dev` en marcha).
