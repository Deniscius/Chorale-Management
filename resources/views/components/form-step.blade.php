@props(['title'])
{{-- A titled section on computers, one step at a time on phones (see form-steps.js). --}}
<section {{ $attributes->merge(['class' => 'form-step space-y-5']) }} data-form-step="{{ $title }}" :class="{ 'step-off': !isCurrent($el) }">
    <h3 class="form-step-title" tabindex="-1">{{ $title }}</h3>
    {{ $slot }}
</section>
