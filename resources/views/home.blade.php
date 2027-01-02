@php
    $brand = config('app.name');
    $home = rtrim(url('/'), '/').'/';
    $pageTitle = 'Logiciel de gestion de chorale paroissiale · '.$brand;
    $description = 'Gérez votre chorale depuis un téléphone : choristes, répétitions, présences, partitions, cotisations et comptabilité. Essai gratuit de 72 heures.';
    $features = [
        ['Les choristes', 'Une fiche par choriste, avec son pupitre et ses coordonnées. Chacun active son compte avec un lien personnel.'],
        ['Les répétitions', 'Fixez le rythme de la semaine une seule fois. Les séances se créent seules et les choristes sont prévenus.'],
        ['Les présences', 'Marquez les présents, les absents et les excusés depuis votre téléphone, pendant la répétition.'],
        ['Les chants et les partitions', 'Rangez les partitions et les enregistrements par voix : soprano, alto, ténor et basse.'],
        ['Les cotisations', 'Voyez qui est à jour. Les rappels partent automatiquement, et le trésorier enregistre chaque paiement reçu.'],
        ['La comptabilité', 'Recettes, dépenses, dons et budgets au même endroit, avec des rapports à imprimer pour le bureau.'],
    ];
    $faq = [
        ['Faut-il installer une application ?', 'Non. Le site s’ouvre dans le navigateur d’un téléphone, d’une tablette ou d’un ordinateur.'],
        ['Les autres chorales peuvent-elles voir nos informations ?', 'Non. Chaque chorale a son propre espace, et chaque personne ne voit que ce que son rôle lui permet.'],
        ['Que se passe-t-il après les 72 heures d’essai ?', 'Aucun paiement n’est prélevé automatiquement. Vos données sont conservées et vous choisissez de continuer ou non.'],
        ['Qui peut utiliser l’application ?', 'Le maître de chœur, le président, le secrétaire, le trésorier, les commissions et tous les choristes, chacun avec ses propres accès.'],
        ['Les choristes paient-ils leurs cotisations en ligne ?', 'Non. Le trésorier reçoit les paiements comme d’habitude, puis les enregistre pour que chacun voie sa situation.'],
    ];
    $structured = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Organization', '@id' => $home.'#organisation', 'name' => $brand, 'url' => $home, 'logo' => asset('images/icone-512.png')],
        ['@type' => 'WebSite', '@id' => $home.'#site', 'name' => $brand, 'url' => $home, 'inLanguage' => 'fr', 'publisher' => ['@id' => $home.'#organisation']],
        ['@type' => 'SoftwareApplication', 'name' => $brand, 'url' => $home, 'description' => $description, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'inLanguage' => 'fr', 'image' => asset('images/partage.png'), 'publisher' => ['@id' => $home.'#organisation'],
            'offers' => ['@type' => 'Offer', 'price' => \App\Services\SubscriptionPlan::MONTHLY_AMOUNT, 'priceCurrency' => \App\Services\SubscriptionPlan::CURRENCY, 'url' => route('spaces.create')]],
    ]];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ $home }}">
    @if($verification)<meta name="google-site-verification" content="{{ $verification }}">@endif

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $home }}">
    <meta property="og:image" content="{{ asset('images/partage.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $brand }}, le logiciel de gestion de chorale">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#0a6f78">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('brand-icon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('images/icone-180.png') }}">
    <link rel="preload" href="/fonts/figtree-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/figtree-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    @vite('resources/css/app.css')
    <script type="application/ld+json">@json($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)</script>
</head>
<body class="bg-slate-50 font-sans text-slate-900 antialiased">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3">Aller au contenu</a>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-5 py-3">
            <a href="{{ $home }}" class="flex min-h-[44px] items-center gap-3 font-semibold text-choir-900">
                <x-icon name="music" class="h-7 w-7 text-choir-800" /><span>{{ $brand }}</span>
            </a>
            <nav aria-label="Navigation principale" class="flex items-center gap-2">
                <a href="#fonctions" class="hidden min-h-[44px] items-center px-3 text-sm font-medium text-slate-700 hover:underline md:flex">Fonctions</a>
                <a href="#tarif" class="hidden min-h-[44px] items-center px-3 text-sm font-medium text-slate-700 hover:underline md:flex">Tarif</a>
                <a href="#questions" class="hidden min-h-[44px] items-center px-3 text-sm font-medium text-slate-700 hover:underline md:flex">Questions</a>
                <a href="{{ route('login') }}" class="btn btn-secondary">Se connecter</a>
            </nav>
        </div>
    </header>

    <main id="contenu">
        <section class="bg-choir-800 text-white">
            <div class="mx-auto max-w-6xl px-5 pb-12 pt-12 sm:pt-20">
                <h1 class="max-w-3xl text-4xl font-bold leading-tight tracking-tight sm:text-5xl">Le logiciel de gestion pour votre chorale paroissiale</h1>
                <p class="mt-5 max-w-2xl text-lg leading-8 text-choir-100">Choristes, répétitions, présences, partitions, cotisations et comptabilité : tout est réuni dans un seul espace, simple à utiliser depuis un téléphone.</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <a href="{{ route('spaces.create') }}" class="inline-flex min-h-[48px] items-center justify-center rounded-3xl bg-coral px-6 text-center py-3 font-semibold text-slate-950 hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Essayer gratuitement pendant 72 heures</a>
                    <p class="text-sm text-choir-100">Sans paiement automatique à la fin de l’essai.</p>
                </div>
                <img src="{{ asset('images/accueil-gestion-chorale.webp') }}" srcset="{{ asset('images/accueil-gestion-chorale-720.webp') }} 720w, {{ asset('images/accueil-gestion-chorale.webp') }} 1200w" sizes="(min-width: 1152px) 1112px, calc(100vw - 40px)" width="1200" height="750" alt="Page d’accueil d’un espace de chorale : prochaine répétition, tâches à faire et chants à préparer" class="mt-10 h-auto w-full rounded-2xl" fetchpriority="high">
                <p class="mt-3 text-sm text-choir-100">Écran réel, avec des données d’exemple.</p>
            </div>
        </section>

        <section id="fonctions" class="mx-auto max-w-6xl px-5 py-16">
            <h2 class="text-3xl font-bold text-choir-800">Tout ce qu’il faut pour gérer une chorale</h2>
            <p class="mt-3 max-w-2xl leading-7 text-slate-600">Fini les cahiers perdus, les listes en double et les messages éparpillés. Le bureau et les commissions travaillent sur les mêmes informations.</p>
            <div class="mt-10 grid gap-x-10 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($features as [$name, $text])
                    <div class="border-t border-slate-300 pt-5">
                        <h3 class="text-lg font-semibold">{{ $name }}</h3>
                        <p class="mt-2 leading-7 text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-10 max-w-3xl leading-7 text-slate-600">L’application suit aussi les <strong>activités et célébrations</strong>, les <strong>temps liturgiques</strong>, les <strong>instruments</strong>, les <strong>courriers</strong>, les <strong>documents</strong> et le travail des <strong>commissions</strong>.</p>
        </section>

        <section class="border-y border-slate-200 bg-white">
            <div class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-16 md:grid-cols-[1.4fr_1fr]">
                <div>
                    <h2 class="text-3xl font-bold text-choir-800">Pensé pour le téléphone et pour tous les âges</h2>
                    <p class="mt-4 leading-7 text-slate-600">Chaque choriste retrouve son carnet, ses répétitions, ses chants et ses cotisations. Une aide peut lire les écrans à voix haute ou agrandir le texte.</p>
                    <h3 class="mt-8 text-lg font-semibold">Commencer en trois étapes</h3>
                    <ol class="mt-3 list-decimal space-y-3 pl-5 leading-7 text-slate-600">
                        <li>Créez l’espace de votre chorale avec son nom et votre adresse e-mail.</li>
                        <li>Ajoutez les choristes et envoyez à chacun son lien personnel.</li>
                        <li>Fixez le rythme des répétitions et les cotisations. Les rappels suivent.</li>
                    </ol>
                </div>
                <img src="{{ asset('images/repetitions-chorale-mobile.webp') }}" width="540" height="999" loading="lazy" decoding="async" alt="Liste des répétitions d’une chorale sur un téléphone" class="mx-auto h-auto w-full max-w-[260px] rounded-3xl border border-slate-300">
            </div>
        </section>

        <section id="tarif" class="mx-auto max-w-6xl px-5 py-16">
            <h2 class="text-3xl font-bold text-choir-800">Un tarif unique par chorale</h2>
            <p class="mt-5"><span class="text-4xl font-bold">{{ $price }}</span> <span class="text-slate-600">par mois et par chorale</span></p>
            <p class="mt-3 max-w-2xl leading-7 text-slate-600">Le prix est le même quel que soit le nombre de choristes. L’essai de 72 heures est gratuit et donne accès immédiatement à votre espace.</p>
            <a href="{{ route('spaces.create') }}" class="btn btn-primary btn-lg mt-6">Créer l’espace de ma chorale</a>
        </section>

        <section id="questions" class="border-t border-slate-200 bg-white">
            <div class="mx-auto max-w-3xl px-5 py-16">
                <h2 class="text-3xl font-bold text-choir-800">Questions fréquentes</h2>
                <div class="mt-6 divide-y divide-slate-200">
                    @foreach($faq as [$question, $answer])
                        <details class="py-2">
                            <summary class="cursor-pointer py-3 font-semibold">{{ $question }}</summary>
                            <p class="pb-3 leading-7 text-slate-600">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <footer class="bg-choir-900 text-choir-100">
        <div class="mx-auto flex max-w-6xl flex-col gap-4 px-5 py-8 text-sm sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} {{ $brand }}. Logiciel de gestion de chorale, en français.</p>
            <p class="flex flex-wrap gap-x-5"><a href="{{ route('login') }}" class="py-3 underline">Se connecter</a><a href="{{ route('spaces.create') }}" class="py-3 underline">Créer un espace</a></p>
        </div>
    </footer>
</body>
</html>
