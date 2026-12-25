<?php

namespace App\Support;

use Closure;

/**
 * Règle de validation et normalisation E.164 partagée par tous les formulaires
 * membres (création, édition, création rapide cycle, profil membre).
 *
 * Le pays de résidence peut aider à interpréter un numéro national, sans jamais
 * restreindre la validation à ce pays : tout numéro international valide est accepté.
 */
class MemberPhone
{
    /**
     * @return array<int, mixed>
     */
    public static function validationRule(?string $countryField = 'pays_residence', bool $required = true): array
    {
        $rules = [$required ? 'required' : 'nullable', 'string', 'max:30'];
        $rules[] = function (string $attribute, mixed $value, Closure $fail) use ($countryField): void {
            $country = $countryField ? request()->input($countryField) : null;
            $country = PhoneNumberFormatter::normalizeCountry(is_string($country) ? $country : null);
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === null || $value === '') {
                return;
            }
            $value = (string) $value;
            if (PhoneNumberFormatter::isInternational($value)) {
                if (! PhoneNumberFormatter::isValid($value, null)) {
                    $fail('Le numéro de téléphone international est invalide.');
                }

                return;
            }
            if ($country !== null && PhoneNumberFormatter::isValid($value, $country)) {
                return;
            }
            $fail('Veuillez saisir un numéro au format international (ex: +2250707070707) ou un numéro valide pour le pays sélectionné.');
        };

        return $rules;
    }

    public static function normalize(?string $phone, ?string $country = null): ?string
    {
        return PhoneNumberFormatter::normalize($phone, $country);
    }

    public static function sameAsStored(?string $submitted, ?string $stored): bool
    {
        $submitted = PhoneNumberFormatter::trim($submitted);

        return $submitted !== null && $submitted === PhoneNumberFormatter::trim($stored);
    }
}
