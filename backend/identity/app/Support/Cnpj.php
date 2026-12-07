<?php

namespace App\Support;

/**
 * Brazilian CNPJ helpers: normalization, check-digit validation and format.
 *
 * Supports the alphanumeric CNPJ issued by Receita Federal since July 2026
 * (IN RFB 2.229/2024): the first 12 positions may hold letters A–Z, the last
 * 2 (check digits) are always numeric. Each character is worth its ASCII code
 * minus 48 ("0" = 0 … "9" = 9, "A" = 17 … "Z" = 42), with the same modulo-11
 * weights as the numeric CNPJ, so numeric CNPJs keep validating as before.
 */
final class Cnpj
{
    /** Keeps letters and digits, in upper case ("12.ABC.345/01DE-35" -> "12ABC34501DE35"). */
    public static function normalize(?string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value) ?? '');
    }

    /** Accepts masked or unmasked input. */
    public static function isValid(?string $value): bool
    {
        $cnpj = self::normalize($value);

        if (! preg_match('/^[A-Z0-9]{12}\d{2}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false; // wrong shape or repeated sequence (00.000.000/0000-00)
        }

        return substr($cnpj, 12, 2) === self::checkDigits(substr($cnpj, 0, 12));
    }

    /** Computes the two check digits for a 12-character base. */
    public static function checkDigits(string $base): string
    {
        $values = array_map(fn (string $char) => ord($char) - 48, str_split(strtoupper($base)));

        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $weights) {
            $sum = 0;
            foreach ($weights as $i => $weight) {
                $sum += $values[$i] * $weight;
            }
            $remainder = $sum % 11;
            $values[] = $remainder < 2 ? 0 : 11 - $remainder;
        }

        return $values[12].$values[13];
    }

    /** "12345678000195" -> "12.345.678/0001-95". */
    public static function format(?string $value): ?string
    {
        $cnpj = self::normalize($value);

        if (strlen($cnpj) !== 14) {
            return $value === null ? null : $cnpj;
        }

        return substr($cnpj, 0, 2).'.'.substr($cnpj, 2, 3).'.'.substr($cnpj, 5, 3).'/'.substr($cnpj, 8, 4).'-'.substr($cnpj, 12, 2);
    }
}
