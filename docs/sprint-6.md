# WorkSpace · Cierre del sprint 6

Livewire e informes, primera fase (30/11–13/12/2026).

## Qué se ha construido

| Pide el sprint | Qué hay | Documento |
|---|---|---|
| 3 clases Livewire nuevas, 2 de ellas CRUD | `MyBookings` (listado con filtros), `ManageSpaces` (CRUD de espacios) y `ManageIncidents` (CRUD de incidencias). Con `BookingCalendar` del sprint 5 son 4 clases y 2 CRUD | [livewire.md](livewire.md) |
| 2 PDF, uno complejo | Factura (sencillo) y ocupación por periodo (complejo: resumen, ranking, subtotales por espacio, desglose por día, varias páginas) | [informes.md](informes.md) |
| Versión bilingüe | Español y inglés con archivos de traducción (`lang/en.json` y `lang/es/*.php`), selector ES/EN y el idioma guardado en el perfil | [idiomas.md](idiomas.md) |
| Validación de formularios de más de dos campos y tests de CRUD, autorización, PDF y traducciones | Auditoría de los 8 formularios, convertida en test (`ValidationAuditTest`), con un fallo real arreglado | [validacion.md](validacion.md) |
| Ampliación A1 (opcional) | Exportar e importar los recursos con una hoja de cálculo (Laravel Excel), todo o nada | [hojas-calculo.md](hojas-calculo.md) |

Los mínimos se cuentan en el código: `tests/Feature/Project/InventoryTest.php` falla si sobra o falta una clase
Livewire, un PDF, un idioma o una pieza de la A1.

**Cobertura:** la mide el job `Cobertura (SQLite)` del CI en cada PR (pestaña *Summary*). En local:
`php artisan test --exclude-group=concurrency --coverage` (necesita pcov o Xdebug).

## Guion de demostración

Todo se hace en el navegador. Las cuentas de demostración están en `workspace.test` y tienen la contraseña
`password`.

### Preparación

**Atención:** el primer comando borra y reconstruye la base de datos configurada en `.env`.

```bash
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

En `.env`: `APP_LOCALE=es` y `APP_FALLBACK_LOCALE=es`. La A1 necesita las extensiones `gd` y `zip` de PHP
(`extension=gd` y `extension=zip` en `php.ini`).

### 1. Mis reservas (Livewire, sin CRUD) · `usuario1@`

1. Menú **Mis reservas**. Elige un estado en el filtro: el listado cambia sin recargar y la URL lleva
   `?status=…`.
2. Pon "hasta" anterior a "desde": sale el mensaje debajo del campo y el listado no se rompe.
3. **Quitar filtros** deja el listado como al principio.

### 2. CRUD de espacios · `admin@`

1. Ve a `/manager/spaces` y pulsa **Nuevo espacio**. Rellena el formulario con el nombre `  Planta Baja  `
   (con espacios alrededor) y pulsa **Guardar**: "Ya existe un espacio con ese nombre." Es el fallo que
   encontró la auditoría: antes daba un error 500.
2. Crea un espacio "Planta Tercera", edítalo (cambia la ubicación) y bórralo.
3. Intenta borrar **Planta Baja**: no se borra y el mensaje dice que tiene recursos.
4. Con `responsable1@` solo aparece su espacio, y no hay botón de alta ni de borrar.

### 3. CRUD de incidencias · `usuario1@`, `responsable1@`, `admin@`

1. Con `usuario1@`, abre **Incidencias** → **Nueva incidencia**. Pon un título de 3 letras: sale el error. Ábrela
   con un título válido sobre un recurso de Planta Baja: aparece "Abierta" y el botón **Retirar**.
2. Con `responsable1@`, edita la incidencia de un recurso de su espacio y pásala a "En curso". El desplegable
   solo ofrece los estados a los que se puede pasar.
3. Con `usuario1@` otra vez: la incidencia ya no se puede retirar, porque no está abierta. Con `admin@` sí se
   puede borrar.

### 4. PDF sencillo: factura · `contable@`

En `/accounting`, abre una factura y pulsa **Descargar PDF**. Descarga `factura-….pdf` con el cliente, las
reservas y el saldo. Con `usuario2@`, la URL del PDF de una factura de `usuario1@` da 403.

### 5. PDF complejo: ocupación por periodo · `responsable1@`

En `/reports/occupancy`, deja el mes pasado y pulsa **Descargar PDF**. Comprueba:
- el resumen;
- los recursos más ocupados;
- cada espacio con su subtotal y el total;
- el desglose por día en una página nueva;
- "Página N de M" en el pie.

El responsable solo ve su espacio; el administrador, todos.

### 6. Idioma · cualquier usuario

Pulsa **EN** en la cabecera: la página, los mensajes de validación y la paginación pasan a inglés. Cierra
sesión y vuelve a entrar: sigue en inglés, porque el idioma se guarda en el perfil. Vuelve con **ES**.

### 7. A1: hoja de cálculo · `responsable1@`

1. En `/manager/resources` (enlace "Recursos de mis espacios" en la página de responsable), pulsa **Exportar a Excel**: descarga `recursos-AAAA-MM-DD.xlsx` con los recursos de su espacio.
2. Ábrelo y haz estos cambios:
   - Cambia la capacidad de un recurso.
   - Añade una fila con un recurso nuevo.
   - En otra fila escribe `abc` como capacidad.
3. Súbelo en el apartado **Importar desde Excel** y pulsa **Importar**. Sale "Fila N: La capacidad debe ser un número entero." y no se guarda nada.
4. Corrige esa fila e impórtalo otra vez: "Importación terminada: 1 recursos nuevos, 1 actualizados y … sin
   cambios."

### 8. Pruebas

```bash
php artisan test --exclude-group=concurrency
```

Dentro de esa ejecución, `InventoryTest` cuenta los mínimos y `ValidationAuditTest` revisa los mensajes de cada
formulario.

## Límites conocidos del sprint 6

Se suman a los de la sección "Límites conocidos" del README:

- **Livewire:** los de `BookingCalendar` siguen igual. El horario y el responsable de un espacio solo se eligen al
  crearlo. El recurso de una incidencia no se cambia después de abrirla.
- **PDF:** dompdf no ejecuta JavaScript ni Tailwind, así que las vistas PDF llevan su propio CSS y tablas. El
  informe de ocupación no tiene gráficos, solo barras hechas con CSS.
- **Idiomas:**
  - Los números y las fechas usan el formato español en los dos idiomas.
  - Los datos que escriben los usuarios no se traducen.
  - Los comandos Artisan escriben en el idioma por defecto.
- **A1:**
  - Máximo 500 filas y 2 MB por archivo, todo en una petición, sin colas.
  - La importación no borra recursos ni cambia su espacio.

## Para el documento de alcance

Texto para la sección de estado de los sprints:

> **Sprint 6 (Livewire e informes, primera fase) · completado.**
> - Tres clases Livewire nuevas: listado de mis reservas con filtros, CRUD de espacios y CRUD de incidencias.
>   Con la pantalla de reserva del sprint 5 son 4 de 7 clases y 2 de 5 CRUD del mínimo del proyecto.
> - Dos PDF con dompdf: la factura y el informe de ocupación por periodo, de varias páginas con subtotales,
>   ranking y desglose por día.
> - Versión bilingüe español/inglés con archivos de traducción, selector de idioma y el idioma guardado en el
>   perfil.
> - Auditoría de la validación de los 8 formularios de más de dos campos, automatizada como test, que encontró y
>   corrigió un fallo real.
> - Tests de los componentes CRUD, la autorización, los PDF y las traducciones.
> - Ampliación A1: exportación e importación de recursos con hoja de cálculo (Laravel Excel).
>
> Pendiente para el sprint 7: el resto de clases Livewire hasta el mínimo del proyecto.
