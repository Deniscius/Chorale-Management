<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

final class TrustDeploymentProxies extends TrustProxies
{
    public function handle(Request $request, Closure $next)
    {
        $this->restoreClientAddress($request);

        return parent::handle($request, function (Request $request) use ($next) {
            // Render terminates TLS. Use the explicitly configured HTTPS
            // origin without accepting forwarded IP or host headers from peers.
            $origin = (string) config('app.url');
            if (app()->isProduction() && config('deployment.canonical_https') && parse_url($origin, PHP_URL_SCHEME) === 'https') {
                $request->server->set('HTTPS', 'on');
                $request->server->set('SERVER_PORT', 443);
                URL::forceRootUrl($origin);
                URL::forceScheme('https');
            }

            return $next($request);
        });
    }

    /** Behind a shared edge every visitor has the same peer address, hence the same rate limits. */
    private function restoreClientAddress(Request $request): void
    {
        $header = config('deployment.client_ip_header');
        if (! $header || $this->proxies() !== []) {
            return;
        }
        $address = filter_var(trim((string) $request->headers->get($header)), FILTER_VALIDATE_IP);
        if ($address === false) {
            return;
        }
        $packed = inet_pton($address);
        if (strlen($packed) === 16) {
            $packed = str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")
                ? substr($packed, 12)
                // One subscriber owns a whole /64: rotating inside it must not reset the limits.
                : substr($packed, 0, 8).str_repeat("\0", 8);
        }
        $request->server->set('REMOTE_ADDR', inet_ntop($packed));
    }

    protected function proxies(): array
    {
        return config('deployment.trusted_proxies', []);
    }
}
