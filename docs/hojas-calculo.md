# A1: importar y exportar recursos con una hoja de cálculo (sprint 6)

Ampliación A1 con **Laravel Excel** (`maatwebsite/excel` 4, sobre PhpSpreadsheet). En
**Recursos** (`/manager/resources`, responsable y administrador) hay un botón **Exportar a Excel** y un
formulario **Importar desde Excel**.

> Requisito local: PhpSpreadsheet necesita las extensiones `gd` y `zip` de PHP. En Windows, quita el
> `;` de `extension=gd` y `extension=zip` en `php.ini` antes de `composer install`.

## Formato del archivo

Una hoja con estas columnas en la primera fila (las mismas en los dos sentidos, no se traducen):

| Columna | Contenido | Reglas |
|---|---|---|
| `espacio` | Nombre del espacio | Obligatorio; uno de los espacios que gestionas |
| `nombre` | Nombre del recurso | Obligatorio, hasta 255 caracteres |
| `tipo` | `desk`, `room`, `meeting_room` o `projector` | Obligatorio; valor de `ResourceType` |
| `capacidad` | Número entero | Obligatorio, de 0 a 65535 |
| `tarifa_por_hora` | Euros, con hasta 2 decimales | Obligatorio, de 0 a 999999.99 |
| `activo` | `1` o `0` | Opcional |

Son las reglas del formulario de recursos (`App\Livewire\ManageResources`), con el espacio por su nombre.

## Exportar

`ResourcesExport` (`FromQuery`, `WithHeadings`, `WithMapping`, `ShouldAutoSize`) descarga
`recursos-AAAA-MM-DD.xlsx` con los recursos de `User::manageableSpaces()`: el administrador, todos; el
responsable, los de sus espacios. Es la misma consulta que el listado.

## Importar

`ResourcesImport` (`ToCollection`, `WithHeadingRow`, `SkipsEmptyRows`) recibe xlsx o csv (hasta
2048 KB y 500 filas):

1. Valida **todas** las filas con las reglas de la tabla y mensajes en el idioma del usuario. Cada
   error dice su fila: "Fila 3: La capacidad no puede ser negativa." (la fila 1 es la cabecera).
2. Un recurso repetido en el archivo (mismo espacio y nombre) también es un error.
3. **Todo o nada**: si hay algún error no se guarda ninguna fila. Si no, se guardan todas en una
   transacción.
4. Un recurso se identifica por **espacio + nombre** sin distinguir mayúsculas (como
   `UniqueResourceName`): si existe, se actualizan tipo, capacidad, tarifa y, si viene, activo; si no,
   se crea. Un recurso nuevo sin `activo` queda activo.
5. El resultado: "Importación terminada: N recursos nuevos, N actualizados y N sin cambios."

Un archivo que no se puede leer (un xlsx dañado) da un mensaje, no un error 500.

## Permisos

Las rutas `manager.resources.export` y `manager.resources.import` están en el grupo de recursos (rol
responsable o administrador). La exportación pide `ResourcePolicy::viewAny`; la importación,
`ResourcePolicy::create` (`ImportResourcesRequest`). Cada fila solo puede ir a un espacio de
`manageableSpaces()`, que es la misma condición que `ResourcePolicy::update` y `create` para un espacio.

## Tests

`tests/Feature/ResourceSpreadsheetTest.php`: descarga xlsx, columnas y filas exportadas, alcance por
rol, alta y actualización, ida y vuelta (exportar y reimportar sin cambios), todo o nada, cada regla con
su mensaje, duplicados, archivo vacío, tipo y tamaño del archivo, archivo dañado, mensajes en inglés y
acceso.
