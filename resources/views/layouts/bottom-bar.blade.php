@php
    use App\Enums\UserRole;
    $user = auth()->user();
    $links = array_values(array_filter([
        ['route' => 'dashboard', 'label' => 'Accueil', 'icon' => 'home'],
        ['route' => 'personal-notebook.show', 'label' => 'Carnet', 'icon' => 'calendar'],
        $user->canAccessModule(UserRole::MODULE_LITURGIQUE) ? ['route' => 'works.index', 'match' => 'works.*', 'label' => 'Chants', 'icon' => 'book'] : null,
        $user->can('manage-attendance')
            ? ['route' => 'attendance.sheet', 'label' => 'Présences', 'icon' => 'check']
            : ($user->canAccessModule(UserRole::MODULE_LITURGIQUE) ? ['route' => 'voice-space.index', 'label' => 'Ma voix', 'icon' => 'music'] : null),
    ]));
@endphp
{{-- The few daily destinations, within reach of the thumb. Everything else is under Menu. --}}
<nav class="bottom-bar sm:hidden" aria-label="Raccourcis">
    @foreach ($links as $link)
        @php($active = request()->routeIs($link['match'] ?? $link['route']))
        <a href="{{ route($link['route']) }}" wire:navigate @if($active) aria-current="page" @endif>
            <x-icon :name="$link['icon']" class="h-6 w-6" /><span>{{ $link['label'] }}</span>
        </a>
    @endforeach
    <button type="button" @click="open()" aria-controls="sidebar" :aria-expanded="sidebar ? 'true' : 'false'" aria-label="Ouvrir le menu">
        <x-icon name="menu" class="h-6 w-6" /><span>Menu</span>
    </button>
</nav>
