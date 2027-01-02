@php
    $brand = config('app.name');
    $home = rtrim(url('/'), '/').'/';
    $pageTitle = 'Logiciel de gestion de chorale paroissiale · '.$brand;
    $description = 'Gérez votre chorale depuis un téléphone : choristes, répétitions, présences, partitions, cotisations et comptabilité. Essai gratuit de 72 heures.';
    $roles = [
        ['Le maître de chœur', 'Planifie les répétitions, prépare le programme et partage les partitions et les enregistrements par voix.'],
        ['Le trésorier', 'Enregistre les cotisations et les dons, suit les dépenses et imprime ses rapports.'],
        ['Le secrétaire', 'Tient les fiches des choristes, marque les présences et classe les courriers et les documents.'],
        ['Le choriste', 'Retrouve ses répétitions, ses chants et sa situation de cotisation sur son téléphone.'],
    ];
    $steps = [
        ['Créez votre espace', 'Donnez le nom de la chorale et votre adresse e-mail, puis choisissez votre mot de passe.'],
        ['Invitez les choristes', 'Ajoutez-les, puis envoyez à chacun son lien personnel d’activation.'],
        ['Laissez les rappels partir', 'Fixez le rythme des répétitions et les cotisations. Les rappels suivent.'],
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
<body class="bg-white font-sans text-slate-900 antialiased">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3">Aller au contenu</a>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-5 py-3">
            <a href="{{ $home }}" class="flex min-h-[44px] items-center gap-2 font-bold leading-tight text-choir-800 sm:text-lg">
                <x-icon name="music" class="h-7 w-7 shrink-0" /><span>{{ $brand }}</span>
            </a>
            <nav aria-label="Navigation principale" class="flex items-center gap-5">
                <a href="#roles" class="hidden min-h-[44px] items-center font-semibold hover:text-choir-800 hover:underline md:flex">Fonctions</a>
                <a href="#tarif" class="hidden min-h-[44px] items-center font-semibold hover:text-choir-800 hover:underline md:flex">Tarif</a>
                <a href="#questions" class="hidden min-h-[44px] items-center font-semibold hover:text-choir-800 hover:underline md:flex">Questions</a>
                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center whitespace-nowrap rounded-xl border border-choir-800 px-4 font-semibold text-choir-800 hover:bg-choir-50">Se connecter</a>
            </nav>
        </div>
    </header>

    <main id="contenu">
        <section class="overflow-hidden bg-choir-50">
            <div class="mx-auto grid max-w-6xl items-center gap-10 px-5 pt-10 md:grid-cols-2 md:gap-14 md:py-16">
                <div>
                    <h1 class="text-balance text-4xl font-bold leading-[1.1] tracking-tight lg:text-[3.35rem]">Toute la vie de votre chorale, au même endroit</h1>
                    <p class="mt-5 max-w-lg text-lg leading-8 text-slate-600">Le logiciel de gestion des chorales paroissiales : répétitions, présences, partitions, cotisations et comptes.</p>
                    <div class="mt-8 flex flex-col gap-x-6 gap-y-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <a href="{{ route('spaces.create') }}" class="inline-flex min-h-[52px] items-center justify-center whitespace-nowrap rounded-xl bg-choir-800 px-7 font-bold text-white hover:bg-choir-900">Essayer gratuitement</a>
                        <a href="#roles" class="inline-flex min-h-[44px] items-center justify-center whitespace-nowrap font-semibold text-choir-800 underline underline-offset-4">Voir les fonctions</a>
                    </div>
                    <p class="mt-3 text-center text-slate-600 sm:text-left">72 heures d’essai, sans paiement automatique.</p>
                </div>
                <div class="relative h-[390px] md:h-[500px]">
                    <img src="{{ asset('images/gestion-chorale-sur-ordinateur.webp') }}" width="1200" height="750" loading="lazy" decoding="async" alt="Accueil du responsable sur un ordinateur : prochaine répétition, tâches à faire et chants à préparer" class="absolute left-16 top-4 hidden h-[440px] w-auto max-w-none rounded-2xl border border-slate-200 md:block">
                    <img src="{{ asset('images/chorale-sur-telephone.webp') }}" width="540" height="999" fetchpriority="high" alt="Accueil d’une choriste sur son téléphone : sa prochaine répétition et ses chants à préparer" class="relative mx-auto h-auto w-[270px] rounded-[30px] border-[7px] border-slate-950 bg-white md:absolute md:bottom-0 md:left-0 md:mx-0 md:w-[220px]">
                </div>
            </div>
        </section>

        <section id="roles" class="mx-auto max-w-6xl px-5 py-14 sm:py-20">
            <h2 class="text-balance text-3xl font-bold tracking-tight sm:text-4xl">Chacun trouve ce dont il a besoin</h2>
            <p class="mt-3 max-w-2xl text-lg leading-8 text-slate-600">Chaque personne a son propre accès et ne voit que ce qui la concerne.</p>
            <div class="mt-8 grid gap-x-14 md:grid-cols-2">
                @foreach($roles as [$name, $text])
                    <div class="border-t border-slate-200 py-6">
                        <h3 class="text-xl font-semibold">{{ $name }}</h3>
                        <p class="mt-2 leading-7 text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <p class="max-w-3xl border-t border-slate-200 pt-6 leading-7 text-slate-600 md:border-t-0">L’application suit aussi les activités et célébrations, les temps liturgiques, les instruments et le travail des commissions.</p>
        </section>

        <section class="bg-slate-50">
            <div class="mx-auto max-w-6xl px-5 py-14 sm:py-20">
                <h2 class="text-balance text-3xl font-bold tracking-tight sm:text-4xl">Prêt en trois étapes</h2>
                <ol class="mt-8 grid gap-8 md:grid-cols-3">
                    @foreach($steps as [$name, $text])
                        <li class="flex gap-4">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-choir-800 text-lg font-bold text-white" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div><h3 class="text-lg font-semibold">{{ $name }}</h3><p class="mt-1 leading-7 text-slate-600">{{ $text }}</p></div>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-10 max-w-3xl leading-7 text-slate-600"><strong class="text-slate-900">Simple à tout âge.</strong> Une aide lit les écrans à voix haute et agrandit le texte, directement dans l’application.</p>
            </div>
        </section>

        <section id="tarif" class="mx-auto grid max-w-6xl items-center gap-8 px-5 py-14 sm:py-20 md:grid-cols-2 md:gap-14">
            <div>
                <h2 class="text-balance text-3xl font-bold tracking-tight sm:text-4xl">Un seul prix, quel que soit le nombre de choristes</h2>
                <p class="mt-4 text-lg leading-8 text-slate-600">Vous essayez d’abord. Vos données sont conservées à la fin de l’essai, et vous décidez de continuer ou non.</p>
            </div>
            <div class="rounded-2xl bg-choir-800 p-7 text-white sm:p-9">
                <p class="text-5xl font-bold tracking-tight">{{ $price }}</p>
                <p class="mt-2 text-lg">par mois et par chorale</p>
                <a href="{{ route('spaces.create') }}" class="mt-6 flex min-h-[52px] items-center justify-center rounded-xl bg-coral px-5 text-center font-bold text-slate-950 hover:bg-white">Créer l’espace de ma chorale</a>
            </div>
        </section>

        <section id="questions" class="border-t border-slate-200">
            <div class="mx-auto max-w-3xl px-5 py-14 sm:py-20">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Questions fréquentes</h2>
                <div class="mt-6 divide-y divide-slate-200">
                    @foreach($faq as [$question, $answer])
                        <details class="group">
                            <summary class="flex min-h-[60px] cursor-pointer list-none items-center justify-between gap-4 py-4 text-lg font-semibold [&::-webkit-details-marker]:hidden">{{ $question }}<x-icon name="chevron-down" class="h-5 w-5 shrink-0 text-choir-800 transition group-open:rotate-180" /></summary>
                            <p class="pb-5 leading-7 text-slate-600">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <footer class="bg-choir-900 text-choir-100">
        <div class="mx-auto flex max-w-6xl flex-col gap-3 px-5 py-8 sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} {{ $brand }}. Les écrans montrés contiennent des données d’exemple.</p>
            <p class="flex flex-wrap gap-x-6"><a href="{{ route('login') }}" class="py-3 underline">Se connecter</a><a href="{{ route('spaces.create') }}" class="py-3 underline">Créer un espace</a></p>
        </div>
    </footer>
</body>
</html>
