<?php

namespace Tests\Feature;

use App\Services\TenantRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PublicHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'tenancy.registration' => true]);
    }

    public function test_search_engines_can_read_and_index_the_home_page(): void
    {
        // Each request starts clean in production; here a previous test may have rendered a component.
        Livewire::flushState();
        Livewire::forceAssetInjection();
        $page = $this->get('/')->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/').'/">', false)
            ->assertDontSee('noindex')
            ->assertDontSee('google-site-verification')
            ->assertDontSee('livewire.', false)
            ->assertSee(route('spaces.create'))->assertSee(route('login'));
        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        preg_match('/<meta name="description" content="([^"]+)"/', $html, $description);
        $this->assertLessThanOrEqual(160, mb_strlen(html_entity_decode($description[1])));
        preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $html, $data);
        $this->assertSame('SoftwareApplication', json_decode($data[1], true, 512, JSON_THROW_ON_ERROR)['@graph'][2]['@type']);
        preg_match_all('/(?:src|href|content)="'.preg_quote(url('/'), '/').'(\/(?:images|favicon|brand)[^"]+)"/', $html, $files);
        $this->assertNotEmpty($files[1]);
        foreach ($files[1] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_the_verification_code_appears_once_configured(): void
    {
        config(['deployment.google_site_verification' => 'code-de-verification']);
        $this->get('/')->assertSee('<meta name="google-site-verification" content="code-de-verification">', false);
    }

    public function test_robots_and_sitemap_list_only_public_pages_without_using_the_database(): void
    {
        DB::enableQueryLog();
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'))->assertCookieMissing(config('session.cookie'));
        $map = $this->get('/sitemap.xml')->assertOk()->assertCookieMissing(config('session.cookie'));
        $this->assertSame([], DB::getQueryLog());
        $urls = simplexml_load_string($map->getContent())->url;
        $this->assertSame([url('/').'/', route('spaces.create')], [(string) $urls[0]->loc, (string) $urls[1]->loc]);
        $this->assertCount(2, $urls);
    }

    public function test_sign_in_pages_stay_out_of_search_results(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get(route('spaces.create'))->assertOk()->assertDontSee('noindex')->assertSee('<link rel="canonical"', false);
    }

    public function test_the_hosting_address_leads_to_the_official_one(): void
    {
        config(['app.url' => 'https://chorale.example', 'deployment.canonical_https' => true]);
        $this->get('http://service.example/')->assertStatus(301)->assertRedirect('https://chorale.example/');
    }

    public function test_a_signed_in_person_goes_straight_to_their_space(): void
    {
        $user = app(TenantRegistration::class)->create(['organization' => 'Chorale Alpha', 'name' => 'Responsable Alpha', 'username' => 'alpha', 'email' => 'alpha@example.test', 'password' => 'SecretChorale2026']);
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_a_single_choir_installation_has_no_public_page(): void
    {
        config(['tenancy.registration' => false]);
        $this->get('/')->assertRedirect(route('dashboard'));
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap');
    }
}
