<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Settings\Parish;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

final class ChurchProjectProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_one_time_church_project_invitation_provisions_the_linked_space(): void
    {
        config([
            'tenancy.enabled' => true,
            'tenancy.registration' => true,
            'services.church_project.enabled' => true,
            'services.church_project.url' => 'https://church-project.example',
        ]);
        $claim = [
            'choralePublicId' => '11111111-1111-4111-8111-111111111111',
            'choraleNom' => 'Chorale Sainte Cécile',
            'paroissePublicId' => '22222222-2222-4222-8222-222222222222',
            'paroisseNom' => 'Paroisse Saint Paul',
            'doyennePublicId' => '33333333-3333-4333-8333-333333333333',
            'doyenneNom' => 'Doyenné Nord',
        ];
        Http::fakeSequence()->push($claim)->push($claim);

        $this->get(route('spaces.create'))->assertOk()->assertSee('Code de la paroisse')->assertSee('Nom de votre chorale');
        $this->post(route('spaces.store'), [
            'invitation' => 'choir_'.str_repeat('a', 50),
            'name' => 'Responsable Test',
            'username' => 'responsable.test',
            'email' => 'responsable@example.test',
            'password' => 'ChoraleSecret2026',
            'password_confirmation' => 'ChoraleSecret2026',
            'terms' => '1',
            'website' => '',
        ])->assertRedirect(route('dashboard'));

        $tenant = Tenant::query()->where('church_project_chorale_id', $claim['choralePublicId'])->firstOrFail();
        $this->assertSame('Chorale Sainte Cécile', $tenant->name);
        $this->assertSame($claim['paroissePublicId'], $tenant->church_project_paroisse_id);
        $this->assertSame($claim['doyennePublicId'], $tenant->church_project_doyenne_id);
        $this->assertSame('Paroisse Saint Paul', $tenant->church_project_paroisse_name);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/invitations/consume'));
    }

    private const CLAIM = [
        'choralePublicId' => '11111111-1111-4111-8111-111111111111',
        'choraleNom' => 'Chorale Sainte Cécile',
        'paroissePublicId' => '22222222-2222-4222-8222-222222222222',
        'paroisseNom' => 'Paroisse Saint Paul',
        'doyennePublicId' => '33333333-3333-4333-8333-333333333333',
        'doyenneNom' => 'Doyenné Nord',
    ];

    private function enable(): void
    {
        config([
            'tenancy.enabled' => true,
            'tenancy.registration' => true,
            'services.church_project.enabled' => true,
            'services.church_project.url' => 'https://church-project.example',
        ]);
    }

    public function test_a_choir_without_a_parish_code_can_still_register(): void
    {
        $this->enable();
        Http::fake();
        $form = [
            'name' => 'Responsable Test',
            'username' => 'responsable.test',
            'email' => 'responsable@example.test',
            'password' => 'ChoraleSecret2026',
            'password_confirmation' => 'ChoraleSecret2026',
            'terms' => '1',
            'website' => '',
        ];
        $this->post(route('spaces.store'), $form)->assertSessionHasErrors('organization');
        $this->post(route('spaces.store'), [...$form, 'organization' => 'Chorale Libre', 'invitation' => ''])->assertRedirect(route('dashboard'));

        $this->assertNull(Tenant::query()->where('name', 'Chorale Libre')->firstOrFail()->church_project_chorale_id);
        Http::assertNothingSent();
    }

    public function test_an_existing_choir_links_itself_with_the_parish_code(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->enable();
        $code = 'choir_'.str_repeat('a', 50);
        Http::fakeSequence()->push(self::CLAIM)->push(self::CLAIM);

        $this->actingAs($admin);
        Livewire::test(Parish::class)->assertSee('Reliez votre chorale à sa paroisse')
            ->set('invitation', ' '.$code.' ')->call('link')->assertHasNoErrors()->assertSee('Paroisse Saint Paul');

        $tenant = Tenant::findOrFail($admin->tenant_id);
        $this->assertSame(self::CLAIM['choralePublicId'], $tenant->church_project_chorale_id);
        Http::assertSentCount(2);
        $this->get('/parametres/chorale')->assertOk()->assertSee('Paroisse Saint Paul');
    }

    public function test_a_code_is_kept_when_missanye_sleeps_or_when_the_choir_is_taken(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->enable();
        $this->actingAs($admin);
        Http::fake(['*' => Http::sequence()->pushStatus(503)->pushStatus(503)->push(self::CLAIM)]);
        $page = Livewire::test(Parish::class)->set('invitation', 'choir_'.str_repeat('a', 50));
        $page->call('link')->assertHasErrors('invitation')->assertSee('en train de s’ouvrir');

        (new Tenant(['name' => 'Autre', 'slug' => 'autre', 'church_project_chorale_id' => self::CLAIM['choralePublicId']]))
            ->forceFill(['trial_started_at' => now(), 'trial_ends_at' => now()->addDay()])->save();
        $page->call('link')->assertHasErrors('invitation')->assertSee('possède déjà un espace');

        $this->assertNull(Tenant::findOrFail($admin->tenant_id)->church_project_chorale_id);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/consume'));
    }

    public function test_only_the_administrator_links_the_choir(): void
    {
        $director = User::factory()->role(UserRole::Directeur)->create();
        $this->enable();
        $this->actingAs($director);
        Livewire::test(Parish::class)->assertForbidden();
    }

    public function test_an_invalid_invitation_does_not_create_a_space(): void
    {
        config([
            'tenancy.enabled' => true,
            'tenancy.registration' => true,
            'services.church_project.enabled' => true,
            'services.church_project.url' => 'https://church-project.example',
        ]);
        Http::fake(['*' => Http::response(['message' => 'Invitation invalide'], 404)]);
        $before = Tenant::count();

        $this->post(route('spaces.store'), [
            'invitation' => 'choir_'.str_repeat('x', 50),
            'name' => 'Responsable Test',
            'username' => 'responsable.test',
            'email' => 'responsable@example.test',
            'password' => 'ChoraleSecret2026',
            'password_confirmation' => 'ChoraleSecret2026',
            'terms' => '1',
            'website' => '',
        ])->assertSessionHasErrors('invitation');

        $this->assertSame($before, Tenant::count());
        $this->assertGuest();
    }

    public function test_production_refuses_an_insecure_church_project_endpoint_before_sending_the_invitation(): void
    {
        config([
            'app.env' => 'production',
            'tenancy.enabled' => true,
            'tenancy.registration' => true,
            'services.church_project.enabled' => true,
            'services.church_project.url' => 'http://church-project.example',
        ]);
        Http::fake();

        $this->post(route('spaces.store'), [
            'invitation' => 'choir_'.str_repeat('a', 50),
            'name' => 'Responsable Test',
            'username' => 'responsable.test',
            'email' => 'responsable@example.test',
            'password' => 'ChoraleSecret2026',
            'password_confirmation' => 'ChoraleSecret2026',
            'terms' => '1',
            'website' => '',
        ])->assertSessionHasErrors('invitation');

        Http::assertNothingSent();
        $this->assertSame(1, Tenant::count());
    }
}
