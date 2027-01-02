<?php

namespace App\Http\Controllers;

use App\Services\SubscriptionPlan;
use Illuminate\Http\Request;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;

/** Pages lues par les visiteurs et les moteurs de recherche, hors de tout espace de chorale. */
final class HomeController extends Controller
{
    public function show(Request $request)
    {
        if ($request->user() || ! $this->isOpen()) {
            return redirect()->route('dashboard');
        }
        // A single indexed address: the hosting domain serves the same application.
        $origin = (string) config('app.url');
        $host = parse_url($origin, PHP_URL_HOST);
        if (config('deployment.canonical_https') && $host && $request->getHost() !== $host) {
            return redirect()->to(rtrim($origin, '/').'/', 301);
        }
        // This page has no interactive component: do not make visitors download Livewire.
        SupportAutoInjectedAssets::$forceAssetInjection = false;

        return view('home', ['price' => SubscriptionPlan::price(), 'verification' => config('deployment.google_site_verification')]);
    }

    public function robots()
    {
        $lines = ['User-agent: *', 'Disallow:'];
        if ($this->isOpen()) {
            $lines = [...$lines, '', 'Sitemap: '.route('sitemap')];
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function sitemap()
    {
        abort_unless($this->isOpen(), 404);
        $urls = [$this->homeUrl(), route('spaces.create')];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url).'</loc></url>'."\n";
        }

        return response($xml."</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=86400']);
    }

    private function homeUrl(): string
    {
        return rtrim(url('/'), '/').'/';
    }

    private function isOpen(): bool
    {
        return config('tenancy.enabled') && config('tenancy.registration');
    }
}
