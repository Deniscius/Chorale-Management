<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustDeploymentProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DeploymentProxyTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], 0);
        URL::forceRootUrl(null);
        URL::forceScheme(null);
        parent::tearDown();
    }

    public function test_forwarded_headers_are_ignored_from_an_untrusted_peer(): void
    {
        config(['deployment.trusted_proxies' => ['10.1.2.3']]);
        $request = Request::create('http://example.com/login', server: ['REMOTE_ADDR' => '203.0.113.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.5', 'HTTP_X_FORWARDED_PROTO' => 'https']);
        (new TrustDeploymentProxies)->handle($request, function ($request) {
            $this->assertSame('203.0.113.3', $request->ip());
            $this->assertFalse($request->isSecure());

            return response('ok');
        });
    }

    public function test_explicit_proxy_preserves_https_and_the_client_ip(): void
    {
        config(['deployment.trusted_proxies' => ['10.1.2.3']]);
        $request = Request::create('http://example.com/login', server: ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.5', 'HTTP_X_FORWARDED_PROTO' => 'https']);
        (new TrustDeploymentProxies)->handle($request, function ($request) {
            $this->assertSame('198.51.100.5', $request->ip());
            $this->assertTrue($request->isSecure());

            return response('ok');
        });
    }

    public function test_render_uses_its_https_origin_without_trusting_forwarded_headers(): void
    {
        app()->instance('env', 'production');
        config(['deployment.canonical_https' => true, 'deployment.trusted_proxies' => [], 'app.url' => 'https://demo.example.com']);
        $request = Request::create('http://demo.example.com/login', server: ['REMOTE_ADDR' => '203.0.113.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.5', 'HTTP_X_FORWARDED_HOST' => 'evil.example.com']);
        (new TrustDeploymentProxies)->handle($request, function ($request) {
            $this->assertTrue($request->isSecure());
            $this->assertSame('203.0.113.3', $request->ip());
            $this->assertSame('https://demo.example.com/login', route('login'));
            $this->assertTrue(URL::hasValidSignature(Request::create(URL::temporarySignedRoute('login', now()->addMinute()))));

            return response('ok');
        });
    }

    public function test_the_edge_header_gives_each_visitor_their_own_address(): void
    {
        config(['deployment.client_ip_header' => 'CF-Connecting-IP', 'deployment.trusted_proxies' => []]);
        $this->assertSame('198.51.100.5', $this->addressSeen('198.51.100.5'));
        $this->assertSame('198.51.100.5', $this->addressSeen('::ffff:198.51.100.5'));
        $this->assertSame($this->addressSeen('2001:db8:1:2::1'), $this->addressSeen('2001:db8:1:2:ffff::9'));
        $this->assertNotSame($this->addressSeen('2001:db8:1:2::1'), $this->addressSeen('2001:db8:1:3::1'));
        $this->assertSame('10.1.2.3', $this->addressSeen('n’importe quoi'));
    }

    public function test_the_edge_header_is_ignored_unless_enabled(): void
    {
        config(['deployment.client_ip_header' => '', 'deployment.trusted_proxies' => []]);
        $this->assertSame('10.1.2.3', $this->addressSeen('198.51.100.5'));
    }

    public function test_one_visitor_cannot_exhaust_the_limit_of_another(): void
    {
        config(['deployment.client_ip_header' => 'CF-Connecting-IP', 'deployment.trusted_proxies' => []]);
        $from = fn (string $ip) => $this->withHeaders(['CF-Connecting-IP' => $ip])->post('/forgot-password', []);
        foreach (range(1, 5) as $attempt) {
            $from('198.51.100.5')->assertRedirect();
        }
        $from('198.51.100.5')->assertTooManyRequests();
        $from('198.51.100.6')->assertRedirect();
    }

    private function addressSeen(string $header): string
    {
        $seen = '';
        $request = Request::create('http://example.com/login', server: ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_CF_CONNECTING_IP' => $header, 'HTTP_X_FORWARDED_FOR' => '203.0.113.77']);
        (new TrustDeploymentProxies)->handle($request, function ($request) use (&$seen) {
            $seen = $request->ip();

            return response('ok');
        });

        return $seen;
    }
}
