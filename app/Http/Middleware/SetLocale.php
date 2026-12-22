<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idioma de cada petición (sprint 6, versión bilingüe): el del usuario con sesión (columna locale);
 * si no hay sesión iniciada, el que el invitado eligió (guardado en la sesión); si no, el de
 * config('app.locale'). Va en el grupo web, así que también se aplica a las peticiones de Livewire.
 */
class SetLocale
{
    public const SESSION_KEY = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::current());

        return $next($request);
    }

    /**
     * El idioma elegido ahora mismo. Lo usa también el cambio de idioma en vivo (WithLiveLocale).
     */
    public static function current(): string
    {
        $user = auth()->user();
        $locale = $user instanceof User ? $user->locale : session(self::SESSION_KEY);

        return self::isAvailable($locale) ? $locale : config()->string('app.locale');
    }

    /**
     * @phpstan-assert-if-true string $locale
     */
    public static function isAvailable(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, (array) config('app.available_locales'));
    }
}
