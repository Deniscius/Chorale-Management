<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * One month paid on SasPay's hosted page. SasPay has no recurring charge: each month
 * is a new payment. The browser's return is never a proof; only the API is.
 */
final class SasPayCheckout
{
    /** A new month can be bought this many days before the current one ends. */
    public const RENEWAL_DAYS = 10;

    /** A late mobile money confirmation is still looked for during this period. */
    private const FOLLOW_UP_DAYS = 3;

    public static function ready(): bool
    {
        // Sandbox numbers pay with fake money: they must never open a real space.
        return filled(config('tenancy.saspay.api_key')) && ! (config('tenancy.saspay.sandbox') && app()->isProduction());
    }

    public static function payable(Tenant $tenant): bool
    {
        return $tenant->suspended_at === null && ! $tenant->is_free && ! $tenant->paid_perpetual
            && ! $tenant->paid_until?->gt(now()->addDays(self::RENEWAL_DAYS));
    }

    /** Returns the payment page, or null when an earlier payment has just been confirmed. */
    public function start(Tenant $tenant, User $user): ?string
    {
        abort_unless($user->isAdmin() && (int) $user->tenant_id === $tenant->id && $user->hasVerifiedEmail(), 403);
        if (! self::ready()) {
            $this->reject('Le paiement n’est pas encore disponible. Contactez le responsable de la plateforme.');
        }
        // Someone who already paid must not be sent to pay again.
        switch ($this->confirmPending($tenant)) {
            case 'paid': return null;
            case 'error': $this->reject('Votre paiement précédent n’a pas encore pu être vérifié. Pour éviter de payer deux fois, réessayez dans quelques minutes.');
            case 'review': $this->reject('Un paiement a été reçu mais doit être vérifié. Ne payez pas à nouveau : contactez le responsable de la plateforme.');
        }

        return DB::transaction(function () use ($tenant, $user): string {
            $locked = Tenant::lockForUpdate()->findOrFail($tenant->id);
            if (! self::payable($locked)) {
                $this->reject('Cet espace n’a pas de paiement à régler pour le moment.');
            }
            $open = DB::table('subscription_payments')->where('tenant_id', $locked->id)->where('status', 'pending')
                ->where('amount', SubscriptionPlan::MONTHLY_AMOUNT)->where('expires_at', '>', now()->addMinutes(5))->orderByDesc('id')->first();
            if ($open) {
                return $open->checkout_url;
            }
            $expires = now()->addDay()->startOfSecond();
            try {
                $response = $this->client()->post('/checkout-sessions/', [
                    'amount' => SubscriptionPlan::MONTHLY_AMOUNT.'.00', 'currency' => SubscriptionPlan::CURRENCY, 'country' => 'TG',
                    'description' => 'Abonnement d’un mois - Chorale Management',
                    'customer_email' => $user->email, 'customer_name' => $user->name,
                    'return_url' => route('billing.return'), 'expires_at' => $expires->toIso8601String(),
                    'metadata' => ['tenant_id' => $locked->id],
                ]);
                $session = $this->data($response->successful(), $response->status(), $response->json());
                if (! $this->uuid($session['id'] ?? null) || ! $this->trustedPage($session['checkout_url'] ?? null)) {
                    throw new RuntimeException('Unexpected checkout session.');
                }
            } catch (Throwable $e) {
                Log::warning('Ouverture du paiement SasPay impossible.', ['tenant_id' => $locked->id, 'error' => $e::class, 'status' => $e->getCode()]);
                $this->reject('La page de paiement est momentanément indisponible. Aucun montant n’a été débité. Réessayez dans quelques instants.');
            }
            DB::table('subscription_payments')->insert([
                'tenant_id' => $locked->id, 'user_id' => $user->id, 'session_id' => $session['id'],
                'amount' => SubscriptionPlan::MONTHLY_AMOUNT, 'currency' => SubscriptionPlan::CURRENCY, 'checkout_url' => $session['checkout_url'],
                'status' => 'pending', 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $session['checkout_url'];
        });
    }

    /** The most useful outcome for this space: paid, review, error, pending or none. */
    public function confirmPending(Tenant $tenant): string
    {
        $ids = DB::table('subscription_payments')->where('tenant_id', $tenant->id)->where('status', 'pending')->orderByDesc('id')->limit(3)->pluck('id');
        $results = $ids->map(fn ($id) => $this->sync((int) $id));

        return collect(['paid', 'review', 'error', 'pending'])->first(fn ($state) => $results->contains($state), 'none');
    }

    public function sync(int $paymentId): string
    {
        $record = DB::table('subscription_payments')->find($paymentId);
        if (! $record || $record->status !== 'pending') {
            return $record->status ?? 'none';
        }
        try {
            // Same order of locks as the licences: one billing update at a time per space.
            return DB::transaction(function () use ($record): string {
                $tenant = Tenant::lockForUpdate()->findOrFail($record->tenant_id);
                $payment = DB::table('subscription_payments')->where('id', $record->id)->lockForUpdate()->first();
                if ($payment->status !== 'pending') {
                    return $payment->status;
                }
                $session = $this->get('/checkout-sessions/'.$payment->session_id.'/status/');
                if (($session['id'] ?? null) !== $payment->session_id) {
                    throw new RuntimeException('Another session was returned.');
                }
                $changes = ['status' => 'pending'];
                $transactionId = $session['transaction_id'] ?? null;
                if ($this->uuid($transactionId)) {
                    $transaction = $this->get('/payments/'.$transactionId.'/verify/');
                    if (($transaction['id'] ?? null) !== $transactionId) {
                        throw new RuntimeException('Another transaction was returned.');
                    }
                    if (($transaction['status'] ?? null) === 'SUCCESS') {
                        $changes = $this->settle($tenant, $payment, $transaction);
                    } elseif (in_array($transaction['status'] ?? null, ['FAILED', 'CANCELLED'], true)) {
                        $changes = $this->unpaid($payment, $session);
                    } elseif ($this->tooOld($payment)) {
                        $changes = ['status' => 'review'];
                    }
                } else {
                    $changes = $this->unpaid($payment, $session);
                }
                DB::table('subscription_payments')->where('id', $payment->id)->update($changes + ['sync_status' => 'ok', 'last_checked_at' => now(), 'updated_at' => now()]);
                if ($changes['status'] === 'paid') {
                    SubscriptionAccess::refresh($tenant);
                }

                return $changes['status'];
            });
        } catch (Throwable $e) {
            // An outage never grants time and never loses the payment: it is checked again later.
            // An unknown session, or one unreadable for days, is left to the owner instead of blocking a new payment.
            $status = $e->getCode() === 404 || $this->tooOld($record) ? 'review' : 'pending';
            DB::table('subscription_payments')->where('id', $record->id)->where('status', 'pending')->update(['status' => $status, 'sync_status' => 'error', 'last_checked_at' => now(), 'updated_at' => now()]);
            Log::warning('Vérification d’un paiement SasPay impossible.', ['payment_id' => $record->id, 'error' => $e::class, 'status' => $e->getCode()]);

            return $status === 'review' ? 'review' : 'error';
        }
    }

    private function settle(Tenant $tenant, object $payment, array $transaction): array
    {
        $amount = $transaction['requested_amount'] ?? null;
        $expected = (is_string($amount) || is_int($amount)) && preg_match('/^'.$payment->amount.'(?:\.0+)?$/D', (string) $amount)
            && ($transaction['currency'] ?? null) === $payment->currency && ($transaction['flow_direction'] ?? null) === 'INBOUND'
            && DB::table('subscription_payments')->where('transaction_id', $transaction['id'])->doesntExist();
        if (! $expected) {
            Log::error('Paiement SasPay à vérifier : le montant ou la transaction ne correspond pas.', ['payment_id' => $payment->id]);

            return ['status' => 'review'];
        }
        // Days already granted, trial included, are never lost by paying early.
        $start = collect([now()->toImmutable()->startOfSecond(), $tenant->paid_until, $tenant->trial_ends_at])->filter()->max();

        return ['status' => 'paid', 'transaction_id' => $transaction['id'], 'paid_at' => now(), 'period_starts_at' => $start, 'period_ends_at' => $start->addMonthNoOverflow()];
    }

    /** A refused payment can be tried again on the same page until the session closes. */
    private function unpaid(object $payment, array $session): array
    {
        $closed = in_array($session['status'] ?? null, ['EXPIRED', 'CANCELLED'], true)
            || $this->tooOld($payment);

        return ['status' => $closed ? 'expired' : 'pending'];
    }

    private function tooOld(object $payment): bool
    {
        return now()->subDays(self::FOLLOW_UP_DAYS)->gt($payment->expires_at);
    }

    private function get(string $path): array
    {
        $response = $this->client()->get($path);

        return $this->data($response->successful(), $response->status(), $response->json());
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('tenancy.saspay.sandbox') ? 'https://sandbox-api.saspay.me/api/v1' : 'https://api.saspay.me/api/v1')
            ->withToken((string) config('tenancy.saspay.api_key'))->acceptJson()->asJson()->connectTimeout(3)->timeout(10)->withoutRedirecting();
    }

    /** SasPay documents an envelope, but its own examples also show the bare object. */
    private function data(bool $successful, int $status, mixed $body): array
    {
        if (! $successful || ! is_array($body) || ($body['success'] ?? true) !== true) {
            throw new RuntimeException('SasPay refused the request.', $status);
        }

        return is_array($body['data'] ?? null) ? $body['data'] : $body;
    }

    private function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $value) === 1;
    }

    private function trustedPage(mixed $url): bool
    {
        return is_string($url) && strlen($url) <= 500 && filter_var($url, FILTER_VALIDATE_URL)
            && parse_url($url, PHP_URL_SCHEME) === 'https' && str_ends_with((string) parse_url($url, PHP_URL_HOST), '.saspay.me');
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
