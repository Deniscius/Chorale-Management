<?php

namespace Tests\Feature;

use App\Enums\BudgetCategory;
use App\Enums\UserRole;
use App\Livewire\Activities\Form as ActivityForm;
use App\Livewire\Budgets\Form as BudgetForm;
use App\Livewire\Instruments\Form as InstrumentForm;
use App\Livewire\Members\Form as MemberForm;
use App\Livewire\Members\Index as Members;
use App\Livewire\Rehearsals\Form as RehearsalForm;
use App\Livewire\Settings\Chorale;
use App\Livewire\Users\Index as Users;
use App\Models\Budget;
use App\Models\Member;
use App\Models\Rehearsal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Validate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

class ScreenQualityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{UserRole, bool}> */
    public static function roles(): array
    {
        $allowed = [UserRole::Admin, UserRole::Directeur, UserRole::Secretaire, UserRole::Tresorier];

        return collect(UserRole::cases())->mapWithKeys(fn ($role) => [$role->value => [$role, in_array($role, $allowed, true)]])->all();
    }

    #[DataProvider('roles')]
    public function test_member_names_only_link_to_files_the_reader_may_open(UserRole $role, bool $allowed): void
    {
        $member = Member::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $list = Livewire::test(Members::class)->assertSee($member->full_name);
        $url = route('members.show', $member);
        $allowed ? $list->assertSee($url) : $list->assertDontSee($url);
        $this->get($url)->assertStatus($allowed ? 200 : 403);
    }

    public function test_choosing_a_pdf_instead_of_a_photo_explains_the_error_without_crashing(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $pdf = UploadedFile::fake()->create('facture.pdf', 10, 'application/pdf');

        Livewire::test(InstrumentForm::class)->set('image', $pdf)->assertOk()->call('save')->assertHasErrors('image');
        Livewire::test(Chorale::class)->set('logo', $pdf)->assertOk()->set('cover', $pdf)->assertOk();
    }

    public function test_a_duplicate_budget_line_tells_what_to_do(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $category = BudgetCategory::cases()[0];
        Budget::factory()->create(['year' => now()->year, 'category' => $category, 'choir_id' => null]);

        Livewire::test(BudgetForm::class)->set('year', (string) now()->year)->set('category', $category->value)
            ->set('allocated_amount', '1000')->call('save')->assertHasErrors('category')
            ->assertSee('Une ligne de budget existe déjà');
    }

    public function test_every_validated_field_has_a_french_name(): void
    {
        $names = require lang_path('fr/validation.php');
        $missing = [];
        foreach (File::allFiles(app_path('Livewire')) as $file) {
            $class = 'App\\Livewire\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                foreach ($property->getAttributes(Validate::class) as $attribute) {
                    $named = $attribute->getArguments()['as'] ?? $attribute->getArguments()['attribute'] ?? null;
                    if (! $named && ! isset($names['attributes'][$property->name])) {
                        $missing[] = $class.'::$'.$property->name;
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'Ajouter ces champs dans lang/fr/validation.php');
    }

    public function test_lists_share_a_single_confirmation_window(): void
    {
        Member::factory()->count(5)->create();
        $html = $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->get(route('members.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'x-data="confirmDialog"'));
        $this->assertSame(1, substr_count($html, 'aria-modal="true"'));
        $this->assertGreaterThanOrEqual(10, substr_count($html, 'x-on:confirm-accepted.stop'));
    }

    public function test_every_window_can_be_closed(): void
    {
        foreach (File::allFiles(resource_path('views/livewire')) as $view) {
            $html = $view->getContents();
            preg_match_all('/<x-modal-panel((?:[^>"]|"[^"]*")*)>/', $html, $windows);
            foreach ($windows[1] as $attributes) {
                $event = preg_match('/close-event="([^"]+)"/', $attributes, $match) ? $match[1] : 'close-form';
                $class = collect(explode('/', str_replace('.blade.php', '', $view->getRelativePathname())))->map(fn ($part) => Str::studly($part))->implode('/');
                $listens = str_contains($html, '@'.$event.'.window') || str_contains(File::get(app_path("Livewire/$class.php")), "On('$event')");
                $this->assertTrue($listens, "$class ne referme pas sa fenêtre ($event).");
            }
        }
    }

    public function test_the_account_window_closes_after_saving(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        Livewire::test(Users::class)->call('create')->assertSet('showForm', true)->dispatch('close-form')->assertSet('showForm', false);
    }

    public function test_an_activity_without_a_fee_has_no_hidden_required_field(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $html = Livewire::test(ActivityForm::class)->html();

        preg_match('/<input[^>]*id="activities-form-participation_fee_amount"[^>]*>/', $html, $field);
        $this->assertStringContainsString('x-bind:required="enabled"', $field[0]);
        $this->assertDoesNotMatchRegularExpression('/\srequired(?=[\s>=])/', $field[0]);
    }

    public function test_choristers_can_be_entered_in_a_row_with_only_their_names(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Secretaire]));

        Livewire::test(MemberForm::class)->assertSee('Enregistrer et ajouter un autre')
            ->set(['first_name' => 'Ama', 'last_name' => 'Kossi', 'phone' => '90 12 34 56', 'voice' => 'alto', 'notes' => 'Essai'])
            ->call('saveAndAddAnother')->assertHasNoErrors()->assertNotDispatched('close-form')
            ->assertSet('first_name', '')->assertSet('phone', null)->assertSet('notes', null)->assertSet('member', null)->assertSet('voice', 'alto')
            ->set(['first_name' => 'Kofi', 'last_name' => 'Kossi'])->call('save')->assertHasNoErrors()->assertDispatched('close-form');

        $this->assertSame(['Ama', 'Kofi'], Member::where('last_name', 'Kossi')->orderBy('id')->pluck('first_name')->all());
        $this->assertSame('+228 90 12 34 56', Member::where('first_name', 'Ama')->value('phone'));
    }

    public function test_the_next_chorister_never_overwrites_the_one_just_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $form = Livewire::test(MemberForm::class)->set(['first_name' => 'Ama', 'last_name' => 'Kossi'])->call('save')->assertSee('Ajouter un autre choriste');
        $form->call('addAnother')->assertSet('activationLink', null)->set(['first_name' => 'Kofi', 'last_name' => 'Kossi'])->call('save')->assertHasNoErrors();

        $this->assertSame(2, Member::where('last_name', 'Kossi')->count());
    }

    public function test_a_refused_series_entry_keeps_what_was_typed(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Secretaire]));

        Livewire::test(MemberForm::class)->set('first_name', 'Ama')->call('saveAndAddAnother')->assertHasErrors('last_name')->assertSet('first_name', 'Ama');
    }

    public function test_a_new_rehearsal_starts_from_the_previous_one(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        Rehearsal::factory()->create(['date' => today()->subWeek(), 'starts_at' => '18:30', 'ends_at' => '20:00', 'venue' => 'Salle Saint-Joseph', 'is_special' => false]);

        Livewire::test(RehearsalForm::class)->assertSet('starts_at', '18:30')->assertSet('ends_at', '20:00')->assertSet('venue', 'Salle Saint-Joseph')
            ->assertSeeHtml('<option value="Salle Saint-Joseph">');
    }

    public function test_optional_details_open_when_filled_or_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $isOpen = fn (string $html) => (bool) preg_match('/<details[^>]*class="optional-fields"[^>]*\sopen\s/', $html);

        $this->assertFalse($isOpen(Livewire::test(MemberForm::class)->html()));
        $this->assertTrue($isOpen(Livewire::test(MemberForm::class)->set(['first_name' => 'Ama', 'last_name' => 'Kossi', 'birth_date' => '2090-01-01'])->call('save')->assertHasErrors('birth_date')->html()));
        $this->assertTrue($isOpen(Livewire::test(MemberForm::class, ['member' => Member::factory()->create(['profession' => 'Enseignante'])])->html()));
    }
}
