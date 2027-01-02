<?php

namespace App\Support;

/** Au Togo un numéro se donne en huit chiffres : l'indicatif est ajouté à la saisie, et reste visible et modifiable. */
class PhoneNumber
{
    public static function fromInput(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $digits = preg_replace('/[\s().-]+/u', '', $value) ?? $value;

        return preg_match('/^[279][0-9]{7}$/D', $digits) ? '+228 '.implode(' ', str_split($digits, 2)) : $value;
    }
}
