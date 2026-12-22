<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Cambio de idioma desde el menú (sprint 6). El invitado lo guarda en la sesión; el usuario con
 * sesión, además, en su perfil (users.locale), para que lo conserve en otros dispositivos y para que
 * sus correos y avisos de Telegram le lleguen en ese idioma.
 *
 * Con JavaScript, resources/js/locale.js lo pide como JSON y cambia los textos sin recargar (A6); sin
 * él, el formulario se envía como siempre y vuelve a la página.
 */
class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse|Response
    {
        $validated = $request->validate(
            ['locale' => ['required', 'string', Rule::in(array_keys((array) config('app.available_locales')))]],
            ['locale.required' => __('Elige un idioma.'), 'locale.string' => __('El idioma no es válido.'), 'locale.in' => __('El idioma no es válido.')],
        );

        $request->session()->put(SetLocale::SESSION_KEY, $validated['locale']);

        $user = $request->user();

        if ($user instanceof User) {
            $user->update(['locale' => $validated['locale']]);
        }

        return $request->expectsJson() ? response()->noContent() : back();
    }
}
