<?php

namespace App;

class TextNormalizer
{
    /** @var array<string, string> */
    private const ACCENT_MAP = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c', 'ý' => 'y', 'ÿ' => 'y',
    ];

    /**
     * Convierte un texto a minúsculas sin acentos ni caracteres especiales.
     * Se usa para búsquedas parciales insensibles a mayúsculas y acentos en SQLite.
     */
    public static function normalize(?string $value): string
    {
        $transliterated = self::transliterate($value);

        if ($transliterated === '') {
            return '';
        }

        return preg_replace('/[^a-z0-9]/', '', $transliterated) ?? '';
    }

    /**
     * Divide una consulta en términos normalizados, descartando separadores.
     *
     * @return list<string>
     */
    public static function tokenize(?string $value): array
    {
        $transliterated = self::transliterate($value);

        if ($transliterated === '') {
            return [];
        }

        $tokens = preg_split('/[^a-z0-9]+/', $transliterated, -1, PREG_SPLIT_NO_EMPTY);

        return $tokens === false ? [] : $tokens;
    }

    private static function transliterate(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return strtr(mb_strtolower($value, 'UTF-8'), self::ACCENT_MAP);
    }
}
