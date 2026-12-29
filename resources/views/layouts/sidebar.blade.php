@php
    use App\Enums\UserRole;

    $sections = [
        [
            'label' => 'Pour moi',
            'items' => [
                ['route' => 'dashboard', 'label' => 'Accueil', 'icon' => 'home'],
                ['route' => 'personal-notebook.show', 'label' => 'Mon carnet', 'icon' => 'calendar'],
                ['route' => 'voice-space.index', 'label' => 'Mon pupitre', 'icon' => 'music', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'profile.edit', 'label' => 'Mes informations', 'icon' => 'user'],
            ],
        ],
        [
            'label' => 'La chorale',
            'items' => [
                ['route' => 'members.index', 'label' => 'Choristes', 'icon' => 'users', 'module' => UserRole::MODULE_MEMBERS],
                ['route' => 'members.onboarding', 'label' => 'Accueil et suivi', 'icon' => 'user-check', 'ability' => 'manage-onboarding'],
                ['route' => 'commissions.index', 'label' => 'Commissions', 'icon' => 'users'],
                ['route' => 'communications.compose', 'label' => 'Messages groupés', 'icon' => 'mail', 'any_module_manage' => [UserRole::MODULE_ACTIVITES, UserRole::MODULE_COURRIERS]],
                ['route' => 'reports.index', 'label' => 'Centre de rapports', 'icon' => 'archive'],
            ],
        ],
        [
            'label' => 'Chants et répétitions',
            'items' => [
                ['route' => 'works.index', 'label' => 'Œuvres & partitions', 'icon' => 'book', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'rehearsals.index', 'label' => 'Répétitions', 'icon' => 'music', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'performances.index', 'label' => 'Célébrations & concerts', 'icon' => 'sparkles', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'seasons.index', 'label' => 'Temps liturgiques', 'icon' => 'calendar', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'choir-masters.index', 'label' => 'Maîtres de chœur', 'icon' => 'users', 'module_manage' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'reminders.index', 'label' => 'Rappels', 'icon' => 'bell', 'module' => UserRole::MODULE_LITURGIQUE],
                ['route' => 'documents.index', 'parameters'=>['commission'=>'commission_liturgique'], 'label'=>'Archives liturgiques', 'icon'=>'archive'],
            ],
        ],
        [
            'label' => 'Activités et présences',
            'items' => [
                ['route' => 'activities.index', 'label' => 'Activités', 'icon' => 'chart', 'module' => UserRole::MODULE_ACTIVITES],
                ['route' => 'attendance.sheet', 'label' => 'Fiches de présence', 'icon' => 'check', 'ability' => 'view-attendance'],
            ],
        ],
        [
            'label' => 'Courriers et archives',
            'items' => [
                ['route' => 'correspondences.index', 'label' => 'Courriers', 'icon' => 'mail', 'module' => UserRole::MODULE_COURRIERS],
                ['route' => 'documents.index', 'parameters'=>['commission'=>'commission_secretariat'], 'label'=>'Archives des courriers', 'icon'=>'archive'],
                ['route' => 'documents.index', 'label' => 'Archives documentaires', 'icon' => 'archive'],
            ],
        ],
        [
            'label' => 'Instruments',
            'items' => [
                ['route' => 'instruments.index', 'label' => 'Inventaire', 'icon' => 'cube', 'module' => UserRole::MODULE_INSTRUMENTS],
                ['route' => 'instruments.units', 'label' => 'Objets et étiquettes', 'icon' => 'archive', 'module' => UserRole::MODULE_INSTRUMENTS],
                ['route' => 'instruments.movements', 'label' => 'Mouvements', 'icon' => 'folder', 'module' => UserRole::MODULE_INSTRUMENTS],
                ['route' => 'instruments.maintenances', 'label' => 'Maintenance', 'icon' => 'wrench', 'module' => UserRole::MODULE_INSTRUMENTS],
                ['route' => 'instruments.ensembles', 'label' => 'Ensembles', 'icon' => 'music', 'module' => UserRole::MODULE_INSTRUMENTS],
            ],
        ],
        [
            'label' => 'Comptabilité',
            'items' => [
                ['route' => 'accounting.dashboard', 'label' => 'Synthèse comptable', 'icon' => 'chart', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'transactions.index', 'label' => 'Recettes & dépenses', 'icon' => 'banknotes', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'contributions.index', 'label' => app(\App\Services\FinancialCatalog::class)->section('contribution'), 'icon' => 'users', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'donations.index', 'label' => app(\App\Services\FinancialCatalog::class)->section('donation'), 'icon' => 'sparkles', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'budgets.index', 'label' => 'Budgets', 'icon' => 'chart', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'accounting.accounts', 'label' => 'Comptes d’opération', 'icon' => 'banknotes', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'accounting.member-expenses', 'label' => 'Avances des choristes', 'icon' => 'banknotes', 'module' => UserRole::MODULE_COMPTABILITE],
                ['route' => 'accounting.members', 'label' => 'Vue des choristes', 'icon' => 'users', 'ability' => 'view-attendance-finance'],
                ['route' => 'attendance.financial-report', 'label' => 'Rapport des présences', 'icon' => 'clock', 'ability' => 'view-attendance-finance'],
            ],
        ],
        [
            'label' => 'Réglages',
            'items' => [
                ['route' => 'users.index', 'label' => 'Utilisateurs', 'icon' => 'cog', 'admin' => true],
                ['route' => 'settings.chorale', 'label' => 'Informations de la chorale', 'icon' => 'building', 'admin' => true],
                ['route' => 'settings.management-years', 'label' => 'Années de travail', 'icon' => 'calendar', 'admin' => true],
                ['route' => 'settings.financial-types', 'label' => 'Types de contribution', 'icon' => 'banknotes', 'admin' => true],
                ['route' => 'settings.email-delivery', 'label' => 'Diagnostic des e-mails', 'icon' => 'mail', 'admin' => true],
                ['label' => 'Journal d’activité', 'route' => 'audit.index', 'icon' => 'clock', 'admin' => true],
            ],
        ],
    ];
@endphp

<div x-cloak x-show="sidebar" class="fixed inset-0 z-40 bg-slate-900/70 backdrop-blur-sm lg:hidden"
    @click="close()" aria-hidden="true"></div>

<aside id="sidebar" x-ref="navigation" :inert="!desktop && !sidebar"
    :role="desktop ? null : 'dialog'" :aria-modal="!desktop && sidebar ? 'true' : null"
    @keydown.tab="trap($event)" :class="sidebar ? 'translate-x-0' : '-translate-x-full'"
    class="app-sidebar fixed inset-y-0 left-0 z-50 flex w-72 flex-col transition-transform duration-200 lg:translate-x-0 lg:w-64"
    aria-label="Navigation principale">

    <div class="sidebar-brand flex min-h-20 shrink-0 items-center gap-3 border-b border-slate-800/80 px-4 py-3">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-700 bg-white p-1 text-slate-900 shadow-sm" aria-hidden="true">
            <x-chorale-logo icon-class="h-7 w-7" class="block h-full w-full object-contain" />
        </span>
        <div class="min-w-0 flex-1">
            <p class="break-words text-sm font-semibold leading-snug text-white">{{ $chorale->name() }}</p>
            <p class="truncate text-xs text-choir-200">{{ $chorale->tagline() }}</p>
        </div>
        <button type="button" @click="close()" aria-label="Fermer le menu"
            class="help-control ml-auto -mr-1.5 rounded-lg p-1.5 text-choir-200 transition hover:bg-slate-800 hover:text-white lg:hidden">
            <x-icon name="x" class="h-5 w-5" />
        </button>
    </div>

    <nav x-ref="navigationScroll" @scroll.passive="rememberNavigationScroll($event)" class="scrollbar-slim flex-1 space-y-1 overflow-y-auto px-3 py-5" aria-label="Sections">
        @foreach ($sections as $section)
            @php
                $visible = collect($section['items'])->filter(function ($item) {
                    if ($item['admin'] ?? false) {
                        return auth()->user()?->can('manage-users');
                    }

                    if (isset($item['any_module_manage'])) {
                        return collect($item['any_module_manage'])->contains(fn ($module) => auth()->user()?->can('manage-module', $module));
                    }

                    if (isset($item['module_manage'])) {
                        return auth()->user()?->can('manage-module', $item['module_manage']);
                    }

                    if (isset($item['module'])) {
                        return auth()->user()?->canAccessModule($item['module']);
                    }

                    if (isset($item['ability'])) {
                        return auth()->user()?->can($item['ability']);
                    }

                    return true;
                });

                $visible = $visible->filter(fn($item) => Route::has($item['route']));
            @endphp

            @if ($visible->isNotEmpty())
                @php
                    $isActive = function ($item) {
                        $active = request()->routeIs($item['route']) || request()->routeIs($item['route'].'*')
                            || ($item['route'] === 'works.index' && request()->routeIs('works.show'));

                        return $item['route'] === 'documents.index'
                            ? $active && request()->query('commission', '') === ($item['parameters']['commission'] ?? '')
                            : $active;
                    };
                    // Personal links stay in view; the other groups open on demand.
                    $personal = $loop->first;
                @endphp
                <details class="nav-group" @if($personal || $visible->contains($isActive)) open @endif>
                    <summary class="nav-group-title">{{ $section['label'] }}<x-icon name="chevron-down" class="h-4 w-4" /></summary>
                    <ul class="space-y-1 pb-2">
                        @foreach ($visible as $item)
                            @php($active = $isActive($item))
                            <li>
                                <a href="{{ route($item['route'], $item['parameters'] ?? []) }}" wire:navigate @click="rememberNavigationScroll(); if (desktop) $el.blur(); close(false)"
                                    aria-current="{{ $active ? 'page' : 'false' }}"
                                    @class([
                                        'nav-item',
                                        'nav-item-active' => $active,
                                        'nav-item-idle' => ! $active,
                                    ])>
                                    <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                    @if ($active)
                                        <span class="sr-only">Page actuelle</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </nav>

    <div class="sidebar-note shrink-0 border-t p-4">
        <p class="text-xs text-choir-200">
            Gestion de la chorale
        </p>
    </div>
</aside>
