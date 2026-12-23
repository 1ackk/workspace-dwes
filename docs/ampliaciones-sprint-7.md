# Ampliaciones del sprint 7: A6, A7 y A8

Después de actualizar el código hay que instalar las dependencias nuevas y compilar:

```bash
composer install
npm ci
npm run build
```

No hay migraciones: `incidents.attachments` ya existía.

## A6 · Cambio de idioma en vivo

Al pulsar `ES` o `EN`, los textos cambian sin recargar y no se pierde lo que haya escrito en un formulario.

| Pieza | Qué hace |
|---|---|
| `resources/js/locale.js` | Intercepta el formulario del selector y reparte el trabajo |
| `LocaleController` | Guarda el idioma. Si se lo piden como JSON responde 204 en vez de redirigir |
| `App\Livewire\Concerns\WithLiveLocale` | En las siete clases Livewire: escucha `locale-changed` y se repinta |

1. `locale.js` guarda el idioma con `fetch`.
2. Lanza el evento `locale-changed`. Cada componente Livewire cambia su idioma y se repinta con sus datos.
3. Pide la misma página en el idioma nuevo y, con `Alpine.morph`, cambia lo que no es Livewire: el menú, el título y las
   páginas como el inicio o el login.

- **Livewire recuerda el idioma de cada componente** y lo repone en cada petición, por encima del middleware
  `SetLocale`. Por eso `changeLocale()` llama a `App::setLocale()`.
- **Los errores visibles se traducen** volviendo a validar esos campos. Los avisos ("Incidencia actualizada") se quitan.
- **Si algo falla, o sin JavaScript**, el formulario se envía como siempre.

## A7 · Editor WYSIWYG

En la descripción de los recursos y de las incidencias: negrita, cursiva, subrayado, título y listas. La descripción del
recurso se ve en el calendario al elegirlo.

| Pieza | Qué hace |
|---|---|
| `x-form.editor` y `resources/js/editor.js` | El editor, con Tiptap. Solo se descarga en las pantallas que lo usan |
| `App\Support\RichText` | Limpia el HTML con `symfony/html-sanitizer` |
| `App\Rules\RichTextLength` | Mínimo y máximo de caracteres **leídos**, sin contar etiquetas |

- **El navegador puede mandar cualquier HTML.** `RichText::clean()` deja nueve etiquetas y ningún atributo. Se aplica al
  guardar y otra vez al mostrar, porque la vista usa `{!! !!}`.
- **No hay enlaces ni imágenes** en el editor: las imágenes van como adjuntos.
- **Las descripciones anteriores** son texto plano: se escapan y se convierten en párrafos al mostrarlas o editarlas.

## A8 · Adjuntos arrastrando y soltando

Hasta 5 archivos por incidencia (JPG, PNG, WebP o PDF, de 5 MB). También se pueden elegir con clic o con el teclado.

| Pieza | Qué hace |
|---|---|
| `x-form.dropzone` | Un `<input type="file">` normal. Al soltar, los archivos se ponen en ese campo |
| `ManageIncidents` | Los valida al soltarlos y los guarda con la incidencia |
| `App\Services\Incidents\IncidentAttachments` | Guarda, busca y borra los archivos |
| `IncidentAttachmentController` | Los abre, con `IncidentPolicy::view` |

- **Quién:** los añade quien abre la incidencia; después, solo quien puede gestionarla. Los abre quien puede verla.
- **Dónde:** disco privado, `storage/app/private/incidents/{id}/`, con un nombre aleatorio. No hay URL pública.
- **El tipo se mira en el contenido:** un HTML llamado `foto.jpg` se rechaza. SVG no se admite, porque puede llevar scripts.
- **Al borrar la incidencia** se borran sus archivos.

> **php.ini:** PHP trae `upload_max_filesize = 2M` y `post_max_size = 8M`. Para subir archivos de 5 MB, pon `6M` y `40M` y
> reinicia el servidor. Si no, la pantalla avisa de que el archivo no se ha podido subir.

## Guion de demostración

Cuentas en `workspace.test`, contraseña `password`.

1. Con `usuario1@`, **Incidencias → Nueva incidencia**. Escribe un título y "Roto" en la descripción, y sal del campo:
   sale el error de los 10 caracteres.
2. Pulsa **EN**: cambia todo, también el error, y el texto sigue ahí.
3. Completa la descripción con negrita y una lista.
4. Arrastra una foto y un archivo `.txt`: el segundo se rechaza. Quítalo y abre la incidencia.
5. Entra en el detalle: formato y miniatura. Copia la dirección de la foto y ábrela con `usuario2@`: 403.
6. Con `admin@`, edita un recurso y escribe su descripción. Se ve en **Reservar** al elegirlo.

## Tests

`LiveLocaleTest`, `RichTextTest` e `IncidentAttachmentsTest`, en `tests/Feature`. Prueban el servidor. Lo que hace el
JavaScript no tiene test automático: se comprobó en Chromium con el recorrido del guion.
