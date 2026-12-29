<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Settings\Chorale;
use App\Livewire\Works\Form;
use App\Models\Document;
use App\Models\Member;
use App\Models\Rehearsal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VoiceResource;
use App\Models\Work;
use App\Services\ChoraleBranding;
use App\Services\TenantRegistration;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

final class SongAndHomeTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function chorister(string $voice = 'soprano'): User
    {
        return User::factory()->role(UserRole::Choriste)->create(['member_id' => Member::factory()->voice($voice)->create(['first_name' => 'Élise', 'status' => 'actif'])->id]);
    }

    public function test_a_song_page_gives_each_chorister_only_their_own_voice(): void
    {
        $work = Work::factory()->create(['title' => 'Panis Angelicus']);
        foreach (['soprano', 'bass'] as $voice) {
            VoiceResource::create(['voice' => $voice, 'work_id' => $work->id, 'title' => 'Piste '.$voice, 'lyrics' => 'Paroles']);
        }

        $this->actingAs($this->chorister())->get(route('works.show', $work))->assertOk()
            ->assertSee('Panis Angelicus')->assertSee('Piste soprano')->assertDontSee('Piste bass');
        $this->actingAs(User::factory()->role(UserRole::Admin)->create())->get(route('works.show', $work))
            ->assertOk()->assertSee('Piste soprano')->assertSee('Piste bass');
        $withoutVoice = User::factory()->role(UserRole::Choriste)->create(['member_id' => null]);
        $this->actingAs($withoutVoice)->get(route('works.show', $work))->assertOk()->assertDontSee('Piste soprano')
            ->assertSee('Votre pupitre n’est pas encore renseigné');
    }

    public function test_the_score_keeps_the_access_rules_of_the_archives(): void
    {
        $score = Document::factory()->create(['commission' => 'commission_liturgique', 'category' => 'Partition', 'visibility' => 'published', 'title' => 'Partition Franck']);
        $work = Work::factory()->create(['score_document_id' => $score->id]);
        $chorister = $this->chorister();

        $this->actingAs($chorister)->get(route('works.show', $work))->assertSee('Ouvrir la partition')->assertSee(route('documents.preview', $score));
        $score->forceFill(['visibility' => 'private'])->saveQuietly();
        $this->actingAs($chorister)->get(route('works.show', $work))->assertOk()->assertDontSee('Ouvrir la partition')->assertSee('La partition est réservée');
    }

    public function test_only_a_readable_score_of_the_liturgical_archives_can_be_linked(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $score = Document::factory()->create(['commission' => 'commission_liturgique', 'category' => 'Partition', 'visibility' => 'published']);
        $other = Document::factory()->create(['commission' => 'commission_liturgique', 'category' => 'Autre', 'visibility' => 'published']);
        $work = Work::factory()->create(['min_voices' => 4]);

        Livewire::actingAs($admin)->test(Form::class, ['work' => $work])->set('score_document_id', (string) $other->id)->call('save')->assertHasErrors('score_document_id');
        Livewire::actingAs($admin)->test(Form::class, ['work' => $work])->set('score_document_id', (string) $score->id)->call('save')->assertHasNoErrors();
        $this->assertSame($score->id, $work->refresh()->score_document_id);
        Livewire::actingAs($admin)->test(Form::class, ['work' => $work])->set('score_document_id', '')->call('save')->assertHasNoErrors();
        $this->assertNull($work->refresh()->score_document_id);
    }

    public function test_a_recording_can_be_linked_to_a_catalogue_song_and_unlinked(): void
    {
        $user = $this->chorister();
        $work = Work::factory()->create();
        $this->actingAs($user)->post(route('voice-space.store'), ['voice' => 'soprano', 'title' => 'Gloria', 'lyrics' => 'Notes', 'work_id' => $work->id])->assertSessionHasNoErrors();
        $resource = VoiceResource::sole();
        $this->assertSame($work->id, $resource->work_id);
        $this->patch(route('voice-space.update', $resource), ['title' => 'Gloria', 'lyrics' => 'Notes', 'work_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($resource->refresh()->work_id);
        $this->post(route('voice-space.store'), ['voice' => 'soprano', 'title' => 'Autre', 'lyrics' => 'Notes', 'work_id' => 999999])->assertSessionHasErrors('work_id');
    }

    public function test_home_shows_songs_to_prepare_and_keeps_birthdays_for_the_leaders(): void
    {
        $this->travelTo('2026-06-10 09:00');
        $birthday = Member::factory()->create(['first_name' => 'Joséphine', 'last_name' => 'Anniversaire', 'status' => 'actif', 'birth_date' => '1980-06-12']);
        Member::factory()->create(['first_name' => 'Lointain', 'status' => 'actif', 'birth_date' => '1980-09-12']);
        Rehearsal::factory()->create(['date' => '2026-06-13', 'status' => 'planifiee'])->works()->attach(Work::factory()->create(['title' => 'Ave Verum']));

        $this->actingAs($this->chorister())->get('/dashboard')->assertOk()->assertSee('Bonjour Élise')->assertSee('Ave Verum')
            ->assertDontSee('Anniversaires de la semaine')->assertDontSee($birthday->full_name);
        $this->actingAs(User::factory()->role(UserRole::Directeur)->create())->get('/dashboard')->assertOk()
            ->assertSee('Anniversaires de la semaine')->assertSee($birthday->full_name)->assertDontSee('Lointain')->assertDontSee('46 ans');
    }

    public function test_photos_in_lists_follow_the_file_permission_and_stay_light(): void
    {
        Storage::fake('local');
        $member = Member::factory()->create(['photo_path' => 'tenants/1/members/face.png']);
        Storage::disk('local')->put($member->photo_path, base64_decode(self::PNG));
        $url = route('members.photo', ['member' => $member, 'miniature' => 1]);
        $leader = User::factory()->role(UserRole::Directeur)->create();

        $this->actingAs($leader)->get('/membres')->assertSee($url);
        $this->get($url)->assertOk();
        $this->actingAs($this->chorister())->get('/membres')->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();

        Storage::disk('local')->put($member->photo_path, str_repeat('a', 500 * 1024));
        $this->actingAs($leader)->get($url)->assertStatus(413);
    }

    public function test_the_group_picture_is_private_to_its_choir_and_removable(): void
    {
        config(['tenancy.enabled' => true, 'private-files.driver' => 'database']);
        Storage::fake('local');
        $spaces = [];
        foreach (['alpha', 'beta'] as $name) {
            $user = app(TenantRegistration::class)->create(['organization' => 'Chorale '.$name, 'name' => 'Responsable', 'username' => $name, 'email' => $name.'@example.test', 'password' => 'TestOnlyChoraleSecret2026!']);
            $spaces[$name] = [Tenant::findOrFail($user->tenant_id), $user];
        }
        [$alpha, $alphaUser] = $spaces['alpha'];
        $url = app(TenantContext::class)->run($alpha->id, function () {
            app(ChoraleBranding::class)->saveCover(UploadedFile::fake()->createWithContent('choeur.png', base64_decode(self::PNG)));

            return route('chorale.cover', ['tenant' => app(TenantContext::class)->id()]);
        });

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($alphaUser)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/dashboard')->assertSee('home-cover');
        $this->actingAs($spaces['beta'][1])->get($url)->assertNotFound();
        $this->get('/dashboard')->assertDontSee('home-cover');

        $this->actingAs($alphaUser);
        app(TenantContext::class)->run($alpha->id, function () use ($alphaUser) {
            Livewire::actingAs($alphaUser)->test(Chorale::class)->call('removeCover')->assertHasNoErrors();
            $this->assertSame(0, DB::table('private_files')->count());
        });
    }
}
