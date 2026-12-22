<?php

namespace App\Support;

use Illuminate\Support\Facades\App;

/**
 * Números e importes en el formato del idioma actual: 1.234,50 € en español y 1,234.50 € en inglés.
 * En las vistas se usan las directivas @money y @number (AppServiceProvider).
 *
 * No usa la extensión intl (Number::format) para no pedir otra extensión de PHP. Las fechas van como
 * dd/mm/aaaa en los dos idiomas: es también el formato del inglés británico.
 */
class Format
{
    public static function number(float|int|string|null $value, int $decimals = 2): string
    {
        return App::isLocale('en')
            ? number_format((float) $value, $decimals, '.', ',')
            : number_format((float) $value, $decimals, ',', '.');
    }

    public static function money(float|int|string|null $value): string
    {
        return self::number($value).' €';
    }
}
