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
        $user = $request->user();
        $locale = $user instanceof User ? $user->locale : $request->session()->get(self::SESSION_KEY);

        if (self::isAvailable($locale)) {
            App::setLocale($locale);
        }

        return $next($request);
    }

    /**
     * @phpstan-assert-if-true string $locale
     */
    public static function isAvailable(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, (array) config('app.available_locales'));
    }
}
