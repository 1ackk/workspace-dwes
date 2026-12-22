<?php

namespace App\Rules;

use App\Support\RichText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Longitud de una descripción con formato (A7). Cuenta los caracteres que se leen, no las etiquetas:
 * con min:10, "<p>Roto</p>" pasaría. También rechaza el HTML que no cabe en la columna TEXT.
 */
class RichTextLength implements ValidationRule
{
    /** Bytes que admite una columna TEXT de MySQL. */
    private const COLUMN_BYTES = 65535;

    public function __construct(private readonly int $max, private readonly int $min = 0) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $html = is_string($value) ? $value : '';
        $length = mb_strlen(RichText::toPlainText($html));

        if ($length < $this->min) {
            $fail(__('La descripción debe tener al menos :min caracteres.', ['min' => $this->min]));
        } elseif ($length > $this->max || strlen($html) > self::COLUMN_BYTES) {
            $fail(__('La descripción no puede superar los :max caracteres.', ['max' => $this->max]));
        }
    }
}
