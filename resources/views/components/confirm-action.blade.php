@props([
    'call', 'message', 'title' => 'Confirmer l’action', 'label' => 'Confirmer',
    'cancelLabel' => 'Annuler', 'buttonClass' => 'btn btn-primary',
    'triggerClass' => 'btn btn-secondary', 'icon' => null, 'iconOnly' => false,
])
{{-- La fenêtre est unique et placée dans la mise en page (layouts/confirm-dialog) :
     la répéter à chaque ligne doublait le poids des listes. --}}
<button type="button" x-data x-on:click="$dispatch('confirm-open', {{ \Illuminate\Support\Js::from([
        'title' => (string) $title, 'message' => (string) $message, 'label' => (string) $label,
        'cancelLabel' => (string) $cancelLabel, 'buttonClass' => (string) $buttonClass,
    ]) }})" x-on:confirm-accepted.stop="$wire.{{ $call }}" class="{{ $triggerClass }}" title="{{ $label }}" aria-label="{{ $label }}">
    @if($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif
    <span @class(['action-text' => $iconOnly])>{{ $label }}</span>
</button>
