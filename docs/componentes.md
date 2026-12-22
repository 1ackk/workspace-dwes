# WorkSpace · Componentes de vista

Los **cinco tipos** que pide el proyecto (M8) son componentes Blade anónimos en
`resources/views/components/form/`. En el sprint 7 se añade `textarea`, que hacía falta en tres CRUD.

Las ampliaciones añaden dos más: `editor` (A7, en Recursos e Incidencias) y `dropzone` (A8, en Incidencias). Están en
[ampliaciones-sprint-7.md](ampliaciones-sprint-7.md).

| Pantalla | `input` | `date` | `select` | `checkbox` | `textarea` |
|---|:-:|:-:|:-:|:-:|:-:|
| Inicio de sesión | ✓ | | | ✓ | |
| Registro | ✓ | | | | |
| Reservar (calendario) | | ✓ | ✓ | | |
| Mis reservas (filtros) | | ✓ | ✓ | | |
| Gestión de reservas | ✓ | ✓ | ✓ | ✓ | |
| Espacios | ✓ | | ✓ | | ✓ |
| Recursos e importación | ✓ | | ✓ | ✓ | |
| Usuarios y roles | ✓ | | ✓ | ✓ | |
| Incidencias | ✓ | | ✓ | | |
| Generar facturas | ✓ | | | | |
| Informes en PDF (periodo) | | ✓ | ✓ | | |

El quinto, `label`, no se escribe en las pantallas: lo pone cada campo con su atributo `label`.

## Qué garantiza cada campo

- Una etiqueta enlazada (`for` / `id`).
- Su mensaje de error debajo, con `aria-invalid` y `aria-describedby`.
- El valor anterior si el envío falla (`old()`), y cualquier atributo extra (`wire:model`, `min`, `step`…), que pasa
  al campo con `$attributes->merge()`. Por eso valen igual en un formulario normal y en uno de Livewire.

## Revisión del sprint 7

- Quedaba un campo escrito a mano: el archivo de la importación de recursos. Ahora usa `x-form.input`.
- Tres vistas repetían el mismo `<textarea>`: ahora es un componente.

`tests/Feature/Project/ViewComponentsTest.php` lo mantiene: existen los cinco, se usan, ninguna pantalla escribe un
campo a mano y cada campo enlaza su etiqueta y su error.
