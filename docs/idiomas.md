# Versión bilingüe (sprints 6 y 7)

La aplicación se puede usar en **español** (por defecto) y en **inglés**. Se hizo en el
sprint 6 y en el 7 se completó y se comprobó pantalla a pantalla: todas las pantallas, los mensajes de validación, los correos, los avisos de Telegram y los
cinco PDF se traducen con los archivos de idioma de Laravel.

## Cómo está hecho

**Los textos del código están en español y son la clave.** Desde el sprint 1 todo texto visible pasa
por `__()` (o `trans_choice()` si tiene plural): `__('Mis reservas')`. Con el idioma en español no
hace falta ningún archivo: si no hay traducción, Laravel devuelve la clave. Para el inglés,
`lang/en.json` tiene una entrada por texto:

```json
"Mis reservas": "My bookings",
"Hola, :name:": "Hello, :name:",
"{1} :count día|[2,*] :count días": "{1} :count day|[2,*] :count days",
```

Los marcadores (`:name`, `:count`…) se escriben igual en los dos idiomas y los plurales tienen las
mismas formas. Hay un test que lo comprueba para cada texto.

| Archivo | Para qué |
|---|---|
| `lang/en.json` | Todos los textos de la aplicación en inglés (515) |
| `lang/es/validation.php` | Mensajes de validación de Laravel en español, para las reglas sin mensaje propio, y los nombres de los campos (`email` → "correo electrónico") |
| `lang/es/auth.php`, `passwords.php`, `pagination.php` | Los demás archivos de Laravel en español |
| `lang/es.json` | Los textos en inglés de la paginación de Laravel y Livewire ("Showing", "results"…) |

En inglés, los mensajes de Laravel salen de sus propios archivos (`vendor/.../lang/en`), por eso no
hay `lang/en/validation.php`.

## Qué idioma se usa

`App\Http\Middleware\SetLocale` (grupo `web`, después de la sesión) decide el idioma de cada
petición, también las de Livewire:

1. El usuario con sesión: su columna `users.locale` (ya existía en el esquema, por defecto `es`).
2. El invitado: el que eligió, guardado en la sesión.
3. Si no hay ninguno o no es válido: `config('app.locale')` (`APP_LOCALE=es`).

Los idiomas que se pueden elegir están en `config('app.available_locales')`.

**El idioma de respaldo también es el español** (`APP_FALLBACK_LOCALE=es`). `trans_choice()` busca el
texto en los archivos del idioma actual y, si no está, usa el de respaldo. En español los textos no
están en ningún archivo (son la clave), así que con respaldo en inglés un plural saldría en inglés
aunque la página esté en español. Lo comprueba el test "a translated text with a plural uses the
right form in both languages".

**Selector:** en el menú hay un botón por idioma (`ES`, `EN`), que manda un POST a `locale.update`
(`LocaleController`). Valida el idioma contra la lista, lo guarda en la sesión y, si hay usuario, en
su perfil, y vuelve a la página anterior. Con JavaScript el cambio es en vivo, sin recargar (A6, en
[ampliaciones-sprint-7.md](ampliaciones-sprint-7.md)); sin él, el formulario funciona igual que antes. Una cuenta nueva se queda con el idioma en el que se
registró.

**Correos y Telegram:** se envían desde la cola, donde no hay petición ni middleware. `User`
implementa `HasLocalePreference` (`preferredLocale()`), así que `Mail::to($user)` renderiza el correo
en el idioma del destinatario sin más código. El aviso de Telegram se construye dentro de
`$this->withLocale($user->preferredLocale(), …)` (trait `Localizable`, el mismo que usan los Mailables).

**Números e importes:** `App\Support\Format` escribe `1.234,50 €` en español y `1,234.50 €` en inglés. En las vistas
se usa con las directivas `@money($importe)` y `@number($valor, $decimales)`.

## Tests

`tests/Feature/BilingualInterfaceTest.php` (sprint 7) comprueba el resultado, no los archivos:

- **Todas las páginas de cada rol**, sacadas de la lista de rutas, sin ningún texto español cuando el usuario ha
  elegido inglés. Una pantalla nueva entra sola en el test.
- **Los cinco CRUD con el formulario abierto y con errores**, y los tres informes en PDF.
- **Ninguna vista tiene un texto escrito fuera de `__()`.**

`tests/Feature/LocalizationTest.php`:

- **Archivos:** todos los textos de `__()`, `trans_choice()` y `@lang` de `app/` y `resources/views`
  tienen traducción en `lang/en.json`, y `en.json` no tiene textos que ya no se usen; las
  traducciones conservan marcadores y plurales; `lang/es/validation.php` tiene todas las reglas de
  Laravel.
- **Selector:** español por defecto; el invitado cambia a inglés (sesión); el usuario lo guarda en su
  perfil; el perfil gana a la sesión; idiomas no válidos; registro en inglés.
- **Pantallas:** una pantalla Livewire y sus mensajes de validación en inglés; etiquetas de los enums;
  una regla sin mensaje propio usa `lang/es/validation.php`.
- **Mensajes:** el correo de confirmación y el aviso de Telegram salen en el idioma del destinatario.

`phpunit.xml` fija `APP_LOCALE=es` y `APP_FALLBACK_LOCALE=es` para que los tests no dependan del `.env` local.

## Cómo añadir un texto

1. Escríbelo en español dentro de `__()` en el código.
2. Añade su traducción a `lang/en.json`.
3. Si se te olvida el paso 2, el test "every text of the application has its English translation"
   falla y dice en qué archivo está el texto.

## Límites

- Las fechas van como `dd/mm/aaaa` en los dos idiomas (en inglés, el formato británico).
- Los nombres que escriben los usuarios (espacios, recursos, incidencias) no se traducen: son datos.
- La salida de los comandos Artisan usa el idioma por defecto.
