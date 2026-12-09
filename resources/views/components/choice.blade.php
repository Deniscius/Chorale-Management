@php
    // Short fixed choices keep the original markup and avoid a controller per table row.
    $searchable = $attributes->has('data-searchable') || substr_count((string) $slot, '<option') > 8;
@endphp
@if(!$searchable || $attributes->has('multiple') || (int) $attributes->get('size', 0) > 1)
    <select {{ $attributes }}>{{ $slot }}</select>
@else
<div x-data="choiceField" x-id="['choices']" class="choice-field" @click.outside="close()" @keydown.escape="if(open) { $event.stopPropagation(); $event.preventDefault(); close(); }" @resize.window="position()" @scroll.window.capture="position()">
    <select {{ $attributes->merge(['data-choice-native' => '']) }} x-ref="native" x-show="!enhanced"
        :aria-hidden="enhanced ? 'true' : null" :tabindex="enhanced ? -1 : null"
        @change="refresh()" x-on:choice-sync="refresh()"
        @focus="if(enhanced) $refs.input.focus()" @invalid="if(enhanced) { $event.preventDefault(); invalid = true; validationMessage = 'Choisissez une option dans la liste.'; $refs.input.focus(); }">{{ $slot }}</select>
    <div x-cloak x-show="enhanced" wire:ignore class="choice-control">
        <div class="choice-input-wrap">
            <input x-ref="input" type="text" role="combobox" class="form-select choice-input" autocomplete="off" spellcheck="false"
                :aria-required="$refs.native.required.toString()" :aria-label="label" :aria-expanded="open.toString()" :aria-controls="$id('choices')" aria-autocomplete="list"
                :aria-activedescendant="open && active >= 0 ? $id('choices') + '-' + active : null"
                :aria-describedby="[description, validationMessage ? $id('choices') + '-validation' : ''].filter(Boolean).join(' ') || null" :aria-invalid="invalid ? 'true' : null" :disabled="disabled"
                :placeholder="placeholder" x-model="query" @focus="show()" @click="show()"
                @input="active = -1; if(!open) show()"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter="if(open) { $event.preventDefault(); choose(visibleOptions[active] || visibleOptions.find(option => !option.disabled && option.value !== '')); }"
                @keydown.tab="close()" @blur="setTimeout(() => { if (!$refs.popup.contains(document.activeElement)) close(); }, 0)" />
        </div>
        <p x-show="validationMessage" :id="$id('choices') + '-validation'" x-text="validationMessage" class="form-error" role="alert"></p>
        <div x-ref="popup" x-show="open" popover="manual" tabindex="0" class="choice-popup" @pointerdown.prevent>
            <p class="choice-count" role="status" aria-live="polite" x-text="matches.length ? matches.length + ' choix' + (matches.length > 100 ? ' · Affinez votre recherche' : '') : 'Aucun résultat. Essayez un autre mot.'"></p>
            <div role="listbox" :id="$id('choices')" :aria-label="label">
                <template x-for="(option, index) in visibleOptions" :key="index">
                    <div role="option" class="choice-option" :id="$id('choices') + '-' + index"
                        :aria-selected="(option.value === value).toString()" :aria-disabled="option.disabled.toString()"
                        :data-active="(index === active).toString()" @mousemove="active = index" @click="choose(option)">
                        <span><small x-show="option.group" x-text="option.group"></small><span x-text="option.text"></span></span>
                        <span x-show="option.value === value" aria-hidden="true">✓</span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endif
