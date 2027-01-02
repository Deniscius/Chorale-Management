@php($saspay = \App\Services\SasPayCheckout::ready())
<div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
    <p class="text-xs font-semibold uppercase tracking-wide text-amber-900">Abonnement de la chorale</p>
    <p class="mt-1 text-2xl font-semibold text-slate-900">{{ \App\Services\SubscriptionPlan::price() }} <span class="text-sm font-normal text-slate-600">/ mois / chorale</span></p>
    <p class="mt-2 text-sm leading-6 text-slate-700">Un seul abonnement couvre l’espace de votre chorale et ses membres. Après les 3 jours gratuits, {{ $saspay ? 'payez un mois pour continuer.' : 'souscrivez sur Chariow pour continuer.' }}</p>
    <p class="mt-2 text-xs leading-5 text-slate-600">{{ $saspay ? 'Paiement par Mobile Money ou carte, mois par mois. Il n’y a aucun prélèvement automatique : vous décidez de chaque paiement.' : 'Renouvellement automatique selon les conditions acceptées sur Chariow et la compatibilité du moyen de paiement. L’essai seul ne déclenche aucun prélèvement.' }}</p>
</div>
