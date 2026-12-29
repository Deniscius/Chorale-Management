{{-- Initials in the colour of the voice, covered by the photo when this viewer may see it. --}}
@props(['member', 'size' => 'h-10 w-10'])
@php($tone = $member->voice?->color() ?? 'slate')
<span {{ $attributes->merge(['class' => "relative flex $size shrink-0 items-center justify-center overflow-hidden rounded-full text-xs font-semibold bg-$tone-100 text-$tone-800"]) }} aria-hidden="true">
    {{ $member->initials }}
    @if ($member->photo_path && auth()->user()?->can('view-member-dossier', $member))
        <img src="{{ route('members.photo', ['member' => $member, 'miniature' => 1]) }}" alt="" loading="lazy" decoding="async"
            onerror="this.remove()" class="absolute inset-0 h-full w-full object-cover">
    @endif
</span>
