<?php

namespace App\Enums;

use App\Enums\Concerns\HasColor;
use App\Enums\Concerns\HasLabel;

enum WorkType: string
{
    case Messe = 'messe';
    case MessePropre = 'messe_propre';
    case Motet = 'motet';
    case Cantique = 'cantique';
    case Psaume = 'psaume';
    case Hymne = 'hymne';
    case Sequence = 'sequence';
    case Chant = 'chant';
    case Benedicite = 'benedicite';

    use HasColor;
    use HasLabel;

    public static function labels(): array
    {
        return [
            self::Messe->value => 'Messe',
            self::MessePropre->value => 'Messe propre',
            self::Motet->value => 'Motet',
            self::Cantique->value => 'Cantique',
            self::Psaume->value => 'Psaume',
            self::Hymne->value => 'Hymne',
            self::Sequence->value => 'Séquence',
            self::Chant->value => 'Chant',
            self::Benedicite->value => 'Bénédicite',
        ];
    }

    /** Categories are named, not colour-coded: colour is kept for voices and statuses. */
    public static function colors(): array
    {
        return array_fill_keys(array_column(self::cases(), 'value'), 'slate');
    }
}
