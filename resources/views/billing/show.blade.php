<x-guest-layout>
    <x-slot name="title">Mon accès</x-slot>
    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $tenant->name }}</span>
    <h2 class="mt-2 text-2xl font-semibold text-slate-900">{{ $tenant->suspended_at ? 'Votre espace est suspendu' : ($tenant->hasAccess() ? 'Votre accès à l’application' : ($linkedSubscription ? 'Votre abonnement est à renouveler' : 'Votre essai est terminé')) }}</h2>
    <p class="mt-3 text-sm leading-6 text-slate-600">
        @if($tenant->suspended_at)
            Votre espace est suspendu. Contactez le responsable de la plateforme.
        @elseif($tenant->is_free)
            Votre accès est gratuit. Vous n’avez rien à payer.
        @elseif($tenant->paid_perpetual)
            Votre accès permanent est actif.
        @elseif($tenant->paid_until?->isFuture())
            Votre accès est actif jusqu’au {{ $tenant->paid_until->format('d/m/Y à H:i') }}.
        @elseif($tenant->trial_ends_at->isFuture())
            Votre essai gratuit se termine le {{ $tenant->trial_ends_at->format('d/m/Y à H:i') }}. Un paiement sera ensuite nécessaire pour continuer.
        @else
            {{ $linkedSubscription ? 'Votre période payée est terminée.' : 'Les 72 heures d’essai sont écoulées.' }} Vos données sont conservées. Activez votre accès pour retrouver votre espace.
        @endif
    </p>
    @unless($tenant->is_free || $tenant->paid_perpetual)<x-subscription-offer />@endunless
    @if(!$tenant->suspended_at)
        @if($canManage)
            @if($saspay)
                <x-input-error :messages="$errors->get('payment')" class="mt-6" />
                @if($reviewPayment)
                    <p class="alert alert-warning mt-6">Un paiement doit être vérifié par le responsable de la plateforme. Contactez-le avant de payer à nouveau.</p>
                @endif
                @if($payable)
                    <form action="{{ route('billing.pay') }}" method="POST" class="mt-6">
                        @csrf
                        <x-primary-button class="w-full justify-center">{{ $tenant->paid_until?->isFuture() ? 'Payer le mois suivant' : 'Payer un mois' }} — {{ \App\Services\SubscriptionPlan::price() }}</x-primary-button>
                        <p class="mt-2 text-sm text-slate-600">Vous choisissez votre moyen de paiement sur la page sécurisée de SasPay. Le montant exact, frais éventuels compris, s’y affiche avant votre accord.@if($tenant->accessEndsAt()?->isFuture()) Le nouveau mois commencera à la fin de votre période actuelle.@endif</p>
                    </form>
                @elseif($tenant->paid_until && ! $tenant->is_free && ! $tenant->paid_perpetual)
                    <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-700">Rien à payer pour le moment. Vous pourrez régler le mois suivant à partir du {{ $tenant->paid_until->subDays(\App\Services\SasPayCheckout::RENEWAL_DAYS)->format('d/m/Y') }}.</p>
                @endif
                @if($pendingPayment)
                    <div class="mt-4">
                        <a href="{{ route('billing.return') }}" class="btn btn-secondary w-full">J’ai payé : vérifier mon paiement</a>
                        <p class="mt-2 text-sm text-slate-600">Cette vérification ne déclenche aucun nouveau paiement.</p>
                    </div>
                @endif
                @if($paidPayments->isNotEmpty())
                    <h3 class="mt-6 font-semibold text-slate-900">Mes paiements</h3>
                    <ul class="mt-2 divide-y divide-slate-200 text-sm text-slate-700">
                        @foreach($paidPayments as $payment)
                            <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ \Carbon\CarbonImmutable::parse($payment->paid_at)->format('d/m/Y') }} · {{ number_format($payment->amount, 0, ',', ' ') }} FCFA</span><span>Jusqu’au {{ \Carbon\CarbonImmutable::parse($payment->period_ends_at)->format('d/m/Y') }}</span></li>
                        @endforeach
                    </ul>
                @endif
            @else
            <div class="mt-6 rounded-xl border border-slate-200 p-4">
                <h3 class="font-semibold text-slate-900">Continuer avec Chariow</h3>
                @if($paymentUrl)
                    <p class="mt-2 text-sm text-slate-600">Souscrivez sur Chariow à {{ \App\Services\SubscriptionPlan::price() }} par mois pour votre chorale. Les conditions du renouvellement automatique et du moyen de paiement sont confirmées sur Chariow.</p>
                    @if(!$tenant->paid_until?->isFuture() && !$tenant->paid_perpetual)
                        <a href="{{ $paymentUrl }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex w-full justify-center rounded-lg bg-choir-800 px-4 py-3 text-sm font-semibold text-white">Souscrire — {{ \App\Services\SubscriptionPlan::price() }} / mois</a>
                    @else
                        <p class="mt-3 text-sm text-slate-600">Votre période payée est active. Consultez votre espace client Chariow depuis votre reçu pour gérer le renouvellement ou la résiliation.</p>
                    @endif
                @else
                    <p class="mt-2 text-sm text-slate-600">Le paiement sera disponible prochainement. Contactez le responsable de la plateforme pour connaître les offres.</p>
                    <button disabled class="mt-4 w-full rounded-lg bg-slate-100 px-4 py-3 text-sm font-semibold text-slate-500">Paiement bientôt disponible</button>
                @endif
            </div>
            @endif
            @if($linkedLicense && $activationReady)
                <form action="{{ route('billing.refresh') }}" method="POST" class="mt-4">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full">Actualiser mon abonnement</button>
                    <p class="mt-2 text-xs text-slate-500">L’application vérifie la licence existante. Aucun nouveau paiement n’est déclenché par cette action.</p>
                </form>
            @endif
            @if($activationReady)
                <form action="{{ route('billing.activate') }}" method="POST" class="mt-6 space-y-3">
                    @csrf
                    <x-input-label for="license_key" value="Déjà payé ? Saisissez votre clé de licence" />
                    <x-text-input id="license_key" name="license_key" type="password" required maxlength="150" autocomplete="off" class="block w-full" />
                    <x-input-error :messages="$errors->get('license_key')" />
                    <x-primary-button class="w-full justify-center">Vérifier et activer mon accès</x-primary-button>
                    <p class="text-xs text-slate-500">La licence doit correspondre à l’adresse e-mail vérifiée de votre compte.</p>
                </form>
            @endif
        @else
            <div class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-700">Demandez à l’administrateur de votre chorale de régler l’accès à cet espace.</div>
        @endif
    @endif
    @if($tenant->hasAccess())<a href="{{ route('dashboard') }}" class="mt-6 block text-center text-sm font-semibold text-slate-900 underline">Retrouver mon espace</a>@endif
    <form action="{{ route('logout') }}" method="POST" class="mt-6 text-center">@csrf<button class="text-sm text-slate-500 underline">Me déconnecter</button></form>
</x-guest-layout>
