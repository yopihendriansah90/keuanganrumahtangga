<?php

namespace App\Support;

final class Rupiah
{
    public static function digits(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim(str_replace("\u{00a0}", ' ', (string) $value));
        if (! preg_match('/\A(?:Rp *)?([0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+)\z/i', $text, $matches)) {
            return null;
        }

        return ltrim(str_replace('.', '', $matches[1]), '0') ?: '0';
    }

    public static function input(mixed $value): string
    {
        $digits = self::digits($value);
        if ($digits !== null && strlen($digits) > 15) {
            return $digits;
        }

        return $digits === null
            ? (is_scalar($value) ? (string) $value : '')
            : preg_replace('/\B(?=([0-9]{3})+(?![0-9]))/', '.', $digits);
    }
}
