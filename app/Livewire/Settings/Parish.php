<?php

namespace App\Livewire\Settings;

use App\Models\Tenant;
use App\Services\ChurchProjectClient;
use App\Services\ParishLink;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Relie la chorale à sa paroisse. Réservé à l'administrateur. */
class Parish extends Component
{
    public string $invitation = '';

    public function mount(): void
    {
        $this->authorizeManage();
    }

    public function link(ParishLink $parish, ChurchProjectClient $missanye): void
    {
        $this->authorizeManage();
        abort_unless($missanye->enabled(), 404);
        $this->invitation = trim($this->invitation);
        $this->validate(['invitation' => ['required', 'string', 'min:40', 'max:200']], [
            'invitation.required' => 'Écrivez le code remis par votre paroisse.',
            'invitation.min' => 'Ce code est incomplet. Copiez-le en entier.',
        ]);
        if (! RateLimiter::attempt('parish-link:'.auth()->id(), 10, fn () => true, 600)) {
            throw ValidationException::withMessages(['invitation' => 'Trop d’essais. Attendez dix minutes.']);
        }

        $parish->link($this->tenant(), $this->invitation);

        $this->reset('invitation');
        $this->dispatch('toast', type: 'success', message: 'Votre chorale est reliée à sa paroisse.');
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail(auth()->user()->tenant_id);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('manage-settings'), 403, "Paramètres réservés à l'administrateur.");
    }

    public function render(ChurchProjectClient $missanye): View
    {
        $tenant = $this->tenant();

        return view('livewire.settings.parish', [
            'enabled' => $missanye->enabled(),
            'linked' => $tenant->church_project_chorale_id !== null,
            'parish' => $tenant->church_project_paroisse_name,
        ]);
    }
}
