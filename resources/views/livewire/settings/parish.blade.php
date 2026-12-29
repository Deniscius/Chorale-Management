<div>
    @if ($enabled || $linked)
        <x-card title="Votre paroisse" :subtitle="$linked ? null : 'Reliez votre chorale à sa paroisse sur Missanye.'" class="mb-6">
            @if ($linked)
                <p class="text-slate-700">Votre chorale est reliée à <strong>{{ $parish ?? 'sa paroisse' }}</strong> sur Missanye.</p>
            @endif
            @if ($enabled)
                @if ($linked)
                    <details class="mt-2" @if ($errors->has('invitation')) open @endif>
                        <summary class="cursor-pointer py-2 text-sm font-medium text-slate-700">Utiliser un nouveau code</summary>
                @endif
                    <form wire:submit="link">
                        <x-input-label for="parish-code" value="Code de la paroisse" />
                        <div class="mt-1 flex flex-col gap-3 sm:flex-row">
                            <x-text-input id="parish-code" type="text" wire:model="invitation" class="block w-full font-mono" maxlength="200" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="parish-code-help" />
                            <button type="submit" class="btn btn-primary justify-center whitespace-nowrap" wire:loading.attr="disabled" wire:target="link">
                                <span wire:loading.remove wire:target="link">Relier</span>
                                <span wire:loading wire:target="link">Vérification…</span>
                            </button>
                        </div>
                        <x-input-error :messages="$errors->get('invitation')" class="mt-1" />
                        <p id="parish-code-help" class="mt-2 text-sm text-slate-500">Demandez-le au secrétariat, qui le trouve dans Missanye, page « Chorales ».</p>
                    </form>
                @if ($linked)
                    </details>
                @endif
            @endif
        </x-card>
    @endif
</div>
