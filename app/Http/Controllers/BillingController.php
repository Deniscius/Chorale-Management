<?php

namespace App\Http\Controllers;

use App\Services\ChariowLicense;
use App\Services\SasPayCheckout;
use App\Services\SubscriptionAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BillingController extends Controller
{
    public function show(Request $request)
    {
        abort_unless(config('tenancy.enabled'), 404);
        if ($request->query('from') === 'expiry' && $request->attributes->get('tenant')?->hasAccess()) {
            return redirect()->route('dashboard')->header('Cache-Control', 'no-store, private');
        }
        $url = (string) config('tenancy.chariow.payment_url');
        $url = filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : null;

        $payments = DB::table('subscription_payments')->where('tenant_id', $request->user()->tenant_id);

        return response()->view('billing.show', ['saspay' => SasPayCheckout::ready(), 'payable' => SasPayCheckout::payable($request->attributes->get('tenant')),
            'pendingPayment' => (clone $payments)->where('status', 'pending')->exists(), 'reviewPayment' => (clone $payments)->where('status', 'review')->exists(),
            'paidPayments' => (clone $payments)->where('status', 'paid')->orderByDesc('id')->limit(6)->get(), 'tenant' => $request->attributes->get('tenant'), 'paymentUrl' => $url, 'canManage' => $request->user()->isAdmin(), 'activationReady' => SubscriptionAccess::chariowReady(), 'linkedLicense' => $linked = DB::table('tenant_licenses')->where('tenant_id', $request->user()->tenant_id)->exists(),
            'linkedSubscription' => $linked || (clone $payments)->where('status', 'paid')->exists()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function pay(Request $request, SasPayCheckout $checkout)
    {
        abort_unless(config('tenancy.enabled') && $request->user()->isAdmin(), 403);
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $url = $checkout->start($request->attributes->get('tenant'), $request->user());

        return $url ? redirect()->away($url) : $this->confirmed($request);
    }

    /** Coming back proves nothing: the payment is read again from SasPay. */
    public function paymentReturn(Request $request, SasPayCheckout $checkout)
    {
        abort_unless(config('tenancy.enabled') && $request->user()->isAdmin(), 403);
        $state = SasPayCheckout::ready() ? $checkout->confirmPending($request->attributes->get('tenant')) : 'none';

        return match ($state) {
            'paid' => $this->confirmed($request),
            'pending' => redirect()->route('billing.show')->with('warning', 'Votre paiement n’est pas encore confirmé. Validez-le sur votre téléphone, puis vérifiez à nouveau dans une minute.'),
            'review' => redirect()->route('billing.show')->with('billing_error', 'Un paiement doit être vérifié. Ne payez pas à nouveau : contactez le responsable de la plateforme.'),
            'error' => redirect()->route('billing.show')->with('billing_error', 'Le paiement n’a pas pu être vérifié pour le moment. Ne payez pas à nouveau : réessayez dans quelques minutes.'),
            default => redirect()->route('billing.show'),
        };
    }

    private function confirmed(Request $request)
    {
        $until = $request->attributes->get('tenant')->fresh()->paid_until;

        return redirect()->route('billing.show')->with('status', 'Paiement confirmé. Votre accès est actif jusqu’au '.$until->format('d/m/Y').'.');
    }

    public function activate(Request $request, ChariowLicense $licenses)
    {
        abort_unless(config('tenancy.enabled') && $request->user()->isAdmin(), 403);
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $data = $request->validate(['license_key' => ['required', 'string', 'max:150', 'regex:/^[a-zA-Z0-9_-]+$/']]);
        $licenses->activate($request->attributes->get('tenant'), $request->user(), $data['license_key']);

        return redirect()->route('dashboard')->with('status', 'Votre accès est activé.');
    }

    public function refresh(Request $request, ChariowLicense $licenses)
    {
        abort_unless(config('tenancy.enabled') && $request->user()->isAdmin(), 403);
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $ids = DB::table('tenant_licenses')->where('tenant_id', $request->user()->tenant_id)->orderByDesc('id')->limit(10)->pluck('id');
        $success = $ids->isNotEmpty();
        foreach ($ids as $id) {
            if (! $licenses->sync((int) $id)) {
                $success = false;
                break;
            }
        }

        return redirect()->route('billing.show')->with($success ? 'status' : 'billing_error', $success ? 'Votre abonnement a été actualisé depuis Chariow.' : 'L’abonnement n’a pas pu être actualisé. Réessayez ou contactez le responsable.');
    }
}
