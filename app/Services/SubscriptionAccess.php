<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/** The paid period is always the latest verified right, whichever provider granted it. */
final class SubscriptionAccess
{
    public static function refresh(Tenant $tenant): void
    {
        $license = DB::table('tenant_licenses')->where('tenant_id', $tenant->id)->where('status', 'active')->max('expires_at');
        $payment = DB::table('subscription_payments')->where('tenant_id', $tenant->id)->where('status', 'paid')->max('period_ends_at');
        $tenant->forceFill(['paid_until' => collect([$license, $payment])->filter()->max()])->save();
    }

    public static function chariowReady(): bool
    {
        return filled(config('tenancy.chariow.api_key')) && filled(config('tenancy.chariow.product_id'));
    }

    public static function syncable(): bool
    {
        return self::chariowReady() || SasPayCheckout::ready();
    }
}
