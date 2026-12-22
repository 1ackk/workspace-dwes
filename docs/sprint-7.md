# WorkSpace · Cierre del sprint 7

Livewire e informes, segunda fase (14/12/2026–10/01/2027).

## Qué se ha construido

| Pide el sprint | Qué hay | Documento |
|---|---|---|
| 3 clases Livewire más, las tres CRUD | `ManageResources`, `ManageUsers` y `ManageBookings`. En total, **7 clases y 5 CRUD** | [livewire.md](livewire.md) |
| 3 PDF más, dos complejos | Confirmación de reserva (sencillo), incidencias y resumen de espacios (complejos). En total, **5 PDF y 3 complejos** | [informes.md](informes.md) |
| Traducción de toda la interfaz | Todas las pantallas por rol, formularios, errores, PDF y formato de los números, en español e inglés | [idiomas.md](idiomas.md) |
| Revisión de los cinco componentes de vista | Todos los campos de la aplicación usan los componentes | [componentes.md](componentes.md) |
| Pruebas de las 7 clases, los 5 CRUD, los 5 PDF y los dos idiomas | `tests/Feature/Livewire`, `tests/Feature/Reports`, `MyBookingPdfTest`, `BilingualInterfaceTest` y `ViewComponentsTest` | [validacion.md](validacion.md) |
| Corregir deuda técnica | Ver la lista de abajo | |

`tests/Feature/Project/InventoryTest.php` cuenta los mínimos en el código y falla si sobra o falta alguno.

Además, las tres ampliaciones opcionales del sprint: **A6** idioma en vivo, **A7** editor WYSIWYG y **A8** adjuntos
arrastrando y soltando. Están en [ampliaciones-sprint-7.md](ampliaciones-sprint-7.md), con su guion de demostración.

## Deuda técnica corregida

- **Informe de ocupación descolocado:** un `float` en el pie repartía 4 páginas en 20 y el pie decía "Página 1 de 0".
- **Factura de un usuario dado de baja:** el detalle y el PDF daban error 500.
- **Un usuario no podía cancelar su reserva en la web** (CU-04): ahora hay un botón en "Mis reservas".
- **Los números en inglés** usaban el formato español.
- **Las páginas de cada rol** decían "Página provisional" y no se llegaba a ellas desde el panel.
- `Resource::available()` tenía un parámetro para editar reservas que no usaba nadie: ahora lo usa `reschedule`.
- La lista de recursos activos estaba copiada en dos componentes: ahora es `Resource::activeOptions()`.

## Guion de demostración

Cuentas en `workspace.test`, con la contraseña `password`. **El primer comando borra la base de `.env`.**

```bash
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Para no borrar la base: `php artisan db:seed --class=RoleSeeder` añade los dos permisos nuevos.

### 1. CRUD de recursos · `responsable1@` y `admin@`

1. Con `responsable1@`, **Panel → Gestión de espacios → Recursos de mis espacios**. Crea un recurso y cámbiale la
   tarifa. No hay botón de borrar.
2. Desmarca "disponible": deja de salir en el calendario.
3. Con `admin@`, intenta borrar un recurso con reservas: el mensaje propone desactivarlo.

### 2. CRUD de usuarios · `admin@` y `recepcion@`

1. Con `admin@`, `/users`: crea un usuario, cámbiale el rol, dalo de baja y recupéralo con el filtro de bajas.
2. Intenta cambiar tu propio rol: no deja.
3. Con `recepcion@` solo se consulta.

### 3. CRUD de reservas · `recepcion@` y `usuario1@`

1. Con `recepcion@`, `/bookings` → **Nueva reserva** para `usuario1@`. Añade un segundo recurso: aparece el precio
   orientativo.
2. Repite la misma franja: "ya está ocupada", y el formulario se queda como estaba.
3. Con `usuario1@`, "Mis reservas" → **Ver detalle** → **Pagar (simulado)**.
4. Con `recepcion@`, **Cambiar** el día de esa reserva. Después, **Cancelar reserva**.
5. Con `admin@`, **Borrar** la cancelada.

### 4. PDF

1. `usuario1@`, detalle de una reserva confirmada → **Descargar confirmación (PDF)**.
2. `responsable1@`, **Panel → Gestión de espacios → Informe de incidencias (PDF)** y **Resumen de espacios (PDF)**.
3. Con `contable@`, `/reports/summary` da 403.

### 5. Idioma

Pulsa **EN** y repite cualquier pantalla: textos, errores, PDF e importes (`1,234.50 €`) cambian.

### 6. Pruebas

```bash
php artisan test --exclude-group=concurrency
```

## Límites conocidos

- Cambiar una reserva no envía correo: los eventos del proyecto son cinco. La pantalla lo avisa.
- Una reserva creada en recepción la tiene que pagar su dueño en 15 minutos.
- Las fechas van como `dd/mm/aaaa` en los dos idiomas (formato británico en inglés).
- Los datos que escriben los usuarios no se traducen.

## Para el documento de alcance

> **Sprint 7 (Livewire e informes, segunda fase) · completado.** Siete clases Livewire, cinco de ellas CRUD
> (espacios, recursos, usuarios, reservas e incidencias); cinco PDF, tres complejos (ocupación, incidencias y resumen
> de espacios); interfaz completa en español e inglés, y revisión de los cinco componentes de vista. Ampliaciones A6
> (idioma en vivo), A7 (editor WYSIWYG) y A8 (adjuntos arrastrando y soltando).
