<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Descripciones con formato (A7, editor WYSIWYG). El editor manda HTML y el navegador puede mandar
 * cualquier cosa, así que aquí se deja solo lo que el editor sabe escribir: unas pocas etiquetas y
 * ningún atributo. Se limpia al guardar y otra vez al mostrar.
 *
 * Las descripciones anteriores al editor son texto plano: se reconocen porque no empiezan por una
 * etiqueta de bloque, y se convierten en párrafos sin perder los saltos de línea.
 */
class RichText
{
    /** Las etiquetas que producen los botones del editor. */
    public const TAGS = ['p', 'br', 'strong', 'em', 'u', 'h3', 'ul', 'ol', 'li'];

    /**
     * El HTML seguro de una descripción, o '' si no tiene ningún texto visible.
     */
    public static function clean(?string $value): string
    {
        $value = trim((string) $value);

        if (! self::isHtml($value)) {
            return self::fromPlainText($value);
        }

        $html = trim(self::sanitizer()->sanitize($value));

        return self::toPlainText($html) === '' ? '' : $html;
    }

    /**
     * Lo que lee una persona, sin etiquetas: para contar caracteres y para los sitios sin HTML.
     */
    public static function toPlainText(?string $value): string
    {
        $value = (string) $value;

        if (! self::isHtml(trim($value))) {
            return trim($value);
        }

        // Sin esto, el final de un párrafo y el principio del siguiente quedarían pegados.
        $text = (string) preg_replace('/<br\s*\/?>|<\/(?:p|h3|li)>/i', "\n", $value);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // \s con /u incluye el espacio duro (&nbsp;), que trim() no quita.
        return (string) preg_replace('/^\s+|\s+$/u', '', $text);
    }

    private static function isHtml(string $value): bool
    {
        return preg_match('/^<(?:p|h3|ul|ol)[\s>]/i', $value) === 1;
    }

    private static function fromPlainText(string $value): string
    {
        $paragraphs = preg_split('/\R{2,}/', $value, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(
            fn (string $paragraph): string => '<p>'.preg_replace('/\R/', '<br />', e($paragraph)).'</p>',
            $paragraphs,
        ));
    }

    private static function sanitizer(): HtmlSanitizer
    {
        // Sin límite propio: por defecto corta el texto sin avisar. El máximo lo valida RichTextLength.
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(-1);

        foreach (self::TAGS as $tag) {
            $config = $config->allowElement($tag);
        }

        return new HtmlSanitizer($config);
    }
}
