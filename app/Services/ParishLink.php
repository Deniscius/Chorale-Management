<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** Relie une chorale à sa paroisse sur Missanye, avec le code remis par la paroisse. */
final class ParishLink
{
    public function __construct(private ChurchProjectClient $missanye) {}

    /** Lit le code sans l'utiliser et refuse une chorale déjà reliée à un autre espace. */
    public function claim(string $token, ?Tenant $tenant = null): array
    {
        $claim = $this->missanye->resolveInvitation($token);
        $taken = Tenant::query()->where('church_project_chorale_id', $claim['choralePublicId'])
            ->when($tenant, fn ($query) => $query->whereKeyNot($tenant->id))->exists();
        if ($taken) {
            throw self::alreadyLinked();
        }

        return $claim;
    }

    public function link(Tenant $tenant, string $token): void
    {
        $claim = $this->claim($token, $tenant);
        if (! $this->missanye->consumeInvitation($token)) {
            throw ValidationException::withMessages(['invitation' => 'La liaison n’a pas abouti. Réessayez ; si le code est refusé, demandez-en un nouveau à votre paroisse.']);
        }
        try {
            $tenant->update(self::attributes($claim));
        } catch (UniqueConstraintViolationException) {
            throw self::alreadyLinked();
        }
    }

    public static function attributes(array $claim): array
    {
        return [
            'church_project_chorale_id' => $claim['choralePublicId'],
            'church_project_paroisse_id' => $claim['paroissePublicId'],
            'church_project_doyenne_id' => $claim['doyennePublicId'],
            'church_project_paroisse_name' => $claim['paroisseNom'],
        ];
    }

    private static function alreadyLinked(): ValidationException
    {
        return ValidationException::withMessages(['invitation' => 'Cette chorale possède déjà un espace. Demandez à son administrateur de vous créer un compte.']);
    }
}
