<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Objet d'un message de répétition consigné dans le journal d'envoi. */
enum ReminderKind: string
{
    case Rappel = 'rappel';
    case Annulation = 'annulation';
    case Maintien = 'maintien';

    use HasLabel;

    public static function labels(): array
    {
        return [
            self::Rappel->value => 'Rappel',
            self::Annulation->value => 'Annulation',
            self::Maintien->value => 'Maintien après annulation',
        ];
    }
}
