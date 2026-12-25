<?php

namespace App\Support;

use libphonenumber\PhoneNumberUtil;

/**
 * Centralise l'analyse, la validation et la normalisation E.164 des numéros
 * de téléphone via propaganistas/laravel-phone (libphonenumber).
 */
class PhoneNumberFormatter
{
    public static function trim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return preg_replace('/[\s\-\.\(\)]+/', '', $value) ?? $value;
    }

    public static function normalizeCountry(?string $country): ?string
    {
        $country = strtoupper(trim((string) $country));
        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }

        try {
            return PhoneNumberUtil::getInstance()->getCountryCodeForRegion($country) > 0
                ? $country
                : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function isInternational(?string $value): bool
    {
        $value = self::trim($value);

        return $value !== null && (str_starts_with($value, '+') || str_starts_with($value, '00'));
    }

    public static function toInternational(?string $value): ?string
    {
        $value = self::trim($value);
        if ($value === null) {
            return null;
        }
        if (str_starts_with($value, '00')) {
            return '+'.substr($value, 2);
        }

        return str_starts_with($value, '+') ? $value : null;
    }

    public static function isValid(?string $value, ?string $country = null): bool
    {
        $value = self::trim($value);
        if ($value === null) {
            return false;
        }
        $country = self::normalizeCountry($country);
        $candidate = self::toInternational($value);

        try {
            if ($candidate !== null) {
                return phone($candidate)->isValid();
            }
            if ($country !== null) {
                return phone($value, $country)->isValid();
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Normalise en E.164 lorsque le numéro est valide ; renvoie la valeur nettoyée sinon.
     */
    public static function normalize(?string $value, ?string $country = null): ?string
    {
        $value = self::trim($value);
        if ($value === null) {
            return null;
        }
        $country = self::normalizeCountry($country);
        $candidate = self::toInternational($value);

        try {
            if ($candidate !== null && phone($candidate)->isValid()) {
                return phone($candidate)->formatE164();
            }
            if ($country !== null && phone($value, $country)->isValid()) {
                return phone($value, $country)->formatE164();
            }
        } catch (\Throwable $e) {
            // Valeur conservée telle quelle pour ne pas détruire un numéro historique.
        }

        return $value;
    }

    public static function detectCountry(?string $value): ?string
    {
        $candidate = self::toInternational($value);
        if ($candidate === null) {
            return null;
        }

        try {
            $country = phone($candidate)->getCountry();

            return $country ? strtoupper($country) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
