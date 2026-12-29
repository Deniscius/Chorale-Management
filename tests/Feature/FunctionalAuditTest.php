<?php

namespace Tests\Feature;

use App\Enums\ContributionStatus;
use App\Enums\EventStatus;
use App\Enums\MemberStatus;
use App\Enums\UserRole;
use App\Livewire\Activities\Form as ActivityForm;
use App\Livewire\Activities\Participants;
use App\Livewire\Attendance\Sheet;
use App\Livewire\Contributions\Index as ContributionsIndex;
use App\Livewire\Correspondences\Form as CorrespondenceForm;
use App\Livewire\Instruments\Index as InstrumentsIndex;
use App\Livewire\Members\Form as MemberForm;
use App\Livewire\Members\Index as MembersIndex;
use App\Livewire\Rehearsals\Index as RehearsalsIndex;
use App\Livewire\Seasons\Form as SeasonForm;
use App\Livewire\Transactions\Form as TransactionForm;
use App\Models\Activity;
use App\Models\Choir;
use App\Models\ChoirCommission;
use App\Models\Contribution;
use App\Models\ContributionCounterReset;
use App\Models\ContributionExemption;
use App\Models\Correspondence;
use App\Models\FinancialType;
use App\Models\Instrument;
use App\Models\InstrumentMovement;
use App\Models\ManagementYear;
use App\Models\Member;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\RehearsalAttendance;
use App\Models\RehearsalRhythm;
use App\Models\Reminder;
use App\Models\User;
use App\Services\ActivityParticipationFee;
use App\Services\ContributionArrears;
use App\Services\ContributionExemptionManager;
use App\Services\ContributionSchedule;
use App\Services\ManagementYearContext;
use App\Services\MonthlyContributionArrears;
use App\Services\PersonalNotebook;
use App\Services\PlatformReminderDispatcher;
use App\Services\ReceiptLedger;
use App\Services\RehearsalPlanner;
use App\Services\ReminderDispatcher;
use App\Services\TenantRegistration;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Defects found while auditing the business rules from end to end. */
final class FunctionalAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-15 10:00:00');
        config(['tenancy.enabled' => true, 'mail.delivery_enabled' => false, 'chorale.reminders.enabled' => true, 'chorale.reminders.queued' => false]);
        $this->admin = app(TenantRegistration::class)->create([
            'organization' => 'Chorale Audit', 'name' => 'Responsable Audit', 'username' => 'audit-admin',
            'email' => 'audit@example.test', 'password' => 'SecretChorale2026',
        ]);
        $this->actingAs($this->admin);
        app(TenantContext::class)->set($this->admin->tenant_id);
        FinancialType::where('code', 'mensuelle')->firstOrFail()->update(['default_amount' => 1000, 'frequency_months' => 1, 'due_day' => 1, 'starts_on' => null]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->set(null);
        parent::tearDown();
    }

    private function member(array $values = []): Member
    {
        return Member::factory()->active()->create(['joined_on' => '2026-06-01', 'left_on' => null, ...$values]);
    }

    private function monthly(Member $member, int $year, int $month, array $values = []): Contribution
    {
        return Contribution::factory()->create(['member_id' => $member->id, 'type_code' => 'mensuelle', 'year' => $year, 'month' => $month,
            'period_starts_on' => sprintf('%04d-%02d-01', $year, $month), 'due_on' => CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString(),
            'due_amount' => 1000, 'paid_amount' => 0, 'paid_on' => null, 'status' => 'retard', ...$values]);
    }

    private function account(UserRole $role, array $member = []): User
    {
        return User::factory()->role($role)->create(['member_id' => $this->member($member)->id]);
    }

    public function test_an_exemption_clears_old_debts_even_when_the_schedule_creates_them_afterwards(): void
    {
        $member = $this->member();

        app(ContributionExemptionManager::class)->create(['member_id' => $member->id, 'type_code' => 'mensuelle', 'starts_on' => '2026-10-01',
            'clears_prior_arrears' => true, 'reason' => 'Décision du bureau', 'approved_by' => $this->admin->id]);

        $entries = Contribution::where('member_id', $member->id)->get();
        $this->assertCount(4, $entries);
        $this->assertSame(0.0, (float) $entries->sum('due_amount'));
        $this->assertTrue($entries->every(fn ($entry) => $entry->status === ContributionStatus::Exoneree));
    }

    public function test_the_schedule_applies_a_recorded_exemption_to_an_unpaid_entry(): void
    {
        $member = $this->member(['joined_on' => '2026-09-01']);
        $entry = $this->monthly($member, 2026, 9);
        ContributionExemption::create(['member_id' => $member->id, 'type_code' => 'mensuelle', 'starts_on' => '2026-09-01', 'reason' => 'Étudiant', 'approved_by' => $this->admin->id]);

        app(ContributionSchedule::class)->sync();

        $this->assertSame(ContributionStatus::Exoneree, $entry->fresh()->status);
        $this->assertSame(0.0, (float) $entry->fresh()->due_amount);
    }

    public function test_months_already_paid_by_a_former_member_are_not_claimed_again(): void
    {
        $member = $this->member(['joined_on' => '2025-10-01', 'left_on' => '2025-12-20']);
        foreach ([10, 11, 12] as $month) {
            $this->monthly($member, 2025, $month, ['paid_amount' => 1000, 'status' => 'payee', 'paid_on' => '2025-12-20']);
        }

        $this->assertSame(0.0, app(MonthlyContributionArrears::class)->for($member)['outstanding']);
    }

    public function test_a_new_start_applies_to_the_notebook_the_counter_and_the_reminders(): void
    {
        $user = $this->account(UserRole::Choriste);
        foreach ([6, 7, 8, 9] as $month) {
            $this->monthly($user->member, 2026, $month);
        }
        ContributionCounterReset::create(['member_id' => $user->member_id, 'type_code' => 'mensuelle', 'starts_on' => '2026-09-01', 'reason' => 'Nouveau départ', 'approved_by' => $this->admin->id]);

        $this->assertSame(1000.0, app(ContributionArrears::class)->currentArrears($user->member));
        $notebook = app(PersonalNotebook::class)->for($user->member);
        $this->assertSame(1000.0, $notebook['outstanding']);
        $this->assertCount(1, $notebook['contributions']);

        app(PlatformReminderDispatcher::class)->dispatchAll();
        $message = $user->notifications()->get()->firstWhere('data.kind', 'contribution');
        $this->assertStringContainsString('1 000 FCFA', $message->data['message']);
    }

    public function test_a_member_receives_one_weekly_message_for_all_unpaid_contributions_and_never_for_the_current_month(): void
    {
        $user = $this->account(UserRole::Choriste);
        $current = $this->account(UserRole::Choriste, ['joined_on' => '2026-10-01']);
        $this->monthly($user->member, 2026, 8);
        $this->monthly($user->member, 2026, 9, ['paid_amount' => 400, 'status' => 'partiel']);
        $this->monthly($current->member, 2026, 10, ['status' => 'due']);

        app(PlatformReminderDispatcher::class)->dispatchAll();
        app(PlatformReminderDispatcher::class)->dispatchAll();

        $messages = $user->notifications()->get()->where('data.kind', 'contribution');
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('1 600 FCFA', $messages->first()->data['message']);
        $this->assertCount(0, $current->notifications()->get()->where('data.kind', 'contribution'));
    }

    public function test_suspended_or_removed_members_receive_no_reminder(): void
    {
        $suspended = $this->account(UserRole::Choriste);
        $removed = $this->account(UserRole::Choriste);
        foreach ([$suspended, $removed] as $user) {
            $this->monthly($user->member, 2026, 9);
        }
        $suspended->member->update(['status' => MemberStatus::Inactif]);
        $removed->member->delete();

        app(PlatformReminderDispatcher::class)->dispatchAll();

        $this->assertSame(0, NotificationDispatch::whereIn('user_id', [$suspended->id, $removed->id])->count());
    }

    public function test_the_month_of_a_manual_contribution_drives_its_period_and_due_date(): void
    {
        $member = $this->member();
        $entry = app(ReceiptLedger::class)->saveContribution(null, ['member_id' => $member->id, 'type_code' => 'mensuelle', 'year' => 2026, 'month' => 10, 'due_amount' => 1000, 'paid_amount' => 0, 'status' => 'due']);
        $this->assertSame(ContributionStatus::Due, $entry->status, 'The current month is not late yet.');
        $this->assertSame('2026-10-31', $entry->due_on->toDateString());

        $entry = app(ReceiptLedger::class)->saveContribution($entry, ['member_id' => $member->id, 'type_code' => 'mensuelle', 'year' => 2026, 'month' => 8, 'due_amount' => 1000, 'paid_amount' => 0, 'status' => 'due']);
        $this->assertSame('2026-08-01', $entry->period_starts_on->toDateString());
        $this->assertSame('2026-08-31', $entry->due_on->toDateString());
        $this->assertSame(ContributionStatus::Retard, $entry->status);
    }

    public function test_a_one_off_contribution_stays_visible_in_the_selected_year_and_partial_debts_are_counted(): void
    {
        $year = ManagementYear::create(['type' => 'pastorale', 'label' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31', 'is_active' => true]);
        app(ManagementYearContext::class)->choose($year->id);
        $type = new FinancialType;
        $type->forceFill(['code' => 'tenue', 'label' => 'Tenue de la chorale', 'kind' => 'contribution', 'frequency_months' => 0])->save();
        app(ReceiptLedger::class)->saveContribution(null, ['member_id' => $this->member()->id, 'type_code' => $type->code, 'year' => 2026, 'month' => 10, 'due_amount' => 5000, 'paid_amount' => 2000, 'paid_on' => '2026-10-10', 'status' => 'due']);

        $stats = Livewire::test(ContributionsIndex::class)->instance()->stats();
        $this->assertSame(1, $stats['total']);
        $this->assertSame(1, $stats['impayees']);
    }

    public function test_amounts_too_large_for_the_ledger_are_refused_by_the_form(): void
    {
        Livewire::test(TransactionForm::class)->set('amount', '99999999999999')->call('save')->assertHasErrors(['amount' => 'max']);
    }

    private function chargeableActivity(array $values = []): Activity
    {
        $commission = ChoirCommission::firstOrCreate(['name_key' => 'activites audit'], ['name' => 'Activités audit', 'kind' => 'permanent', 'mission' => 'Organiser.', 'starts_on' => today(), 'module_key' => 'activites']);

        return Activity::factory()->create(['title' => 'Retraite', 'status' => 'planifiee', 'starts_at' => '2026-11-20 08:00:00', 'ends_at' => null, 'choir_commission_id' => $commission->id,
            'participation_fee_enabled' => true, 'participation_fee_amount' => 3000, 'participation_fee_due_on' => '2026-11-15', ...$values]);
    }

    public function test_two_activities_with_the_same_title_can_both_ask_for_a_fee(): void
    {
        $member = $this->member();
        foreach ([1, 2] as $edition) {
            $activity = $this->chargeableActivity();
            $activity->participants()->attach($member->id, ['status' => 'invite', 'hours' => 0]);
            $this->assertSame(1, app(ActivityParticipationFee::class)->syncExisting($activity));
        }
        $this->assertSame(2, Contribution::where('member_id', $member->id)->whereNotNull('activity_id')->count());
    }

    public function test_unpaid_fees_follow_the_activity_and_payments_are_kept(): void
    {
        [$leaving, $staying, $paid, $adjusted] = [$this->member(), $this->member(), $this->member(), $this->member()];
        $activity = $this->chargeableActivity();
        foreach ([$leaving, $staying, $paid, $adjusted] as $member) {
            $activity->participants()->attach($member->id, ['status' => 'invite', 'hours' => 0]);
        }
        app(ActivityParticipationFee::class)->syncExisting($activity);
        $fee = fn (Member $member) => Contribution::where('activity_id', $activity->id)->where('member_id', $member->id)->first();
        app(ReceiptLedger::class)->saveContribution($fee($paid), ['paid_amount' => 3000, 'paid_on' => '2026-10-15']);
        $fee($adjusted)->update(['due_amount' => 1500]);

        Livewire::test(Participants::class, ['activity' => $activity])->call('remove', $leaving->id);
        $this->assertNull($fee($leaving));

        Livewire::test(ActivityForm::class, ['activity' => $activity->fresh()])->set('participation_fee_amount', '4000')->set('participation_fee_due_on', '2026-11-10')->call('save')->assertHasNoErrors();
        $this->assertSame(4000.0, (float) $fee($staying)->due_amount);
        $this->assertSame('2026-11-10', $fee($staying)->due_on->toDateString());
        $this->assertSame(1500.0, (float) $fee($adjusted)->due_amount);
        $this->assertSame(3000.0, (float) $fee($paid)->due_amount);

        Livewire::test(ActivityForm::class, ['activity' => $activity->fresh()])->set('status', 'annulee')->call('save')->assertHasNoErrors();
        $this->assertNull($fee($staying));
        $this->assertSame(3000.0, (float) $fee($paid)->paid_amount);
    }

    public function test_only_an_administrator_can_close_the_access_of_a_responsible_person(): void
    {
        $secretary = $this->account(UserRole::Secretaire);
        $director = $this->account(UserRole::Directeur);

        $screen = Livewire::actingAs($secretary)->test(MembersIndex::class);
        $screen->call('ban', $director->member_id)->assertHasErrors('operation');
        $screen->call('delete', $director->member_id)->assertHasErrors('operation');
        Livewire::actingAs($secretary)->test(MemberForm::class, ['member' => $director->member])->set('status', 'inactif')->call('save')->assertHasErrors('status');
        $this->assertSame(MemberStatus::Actif, $director->member->fresh()->status);

        Livewire::actingAs($this->admin)->test(MembersIndex::class)->call('ban', $director->member_id)->assertHasNoErrors();
        $this->assertSame(MemberStatus::Inactif, $director->member->fresh()->status);
    }

    public function test_leaving_and_coming_back_from_the_form_update_the_leaving_date(): void
    {
        $member = $this->member();
        Livewire::test(MemberForm::class, ['member' => $member])->set('status', 'inactif')->call('save')->assertHasNoErrors();
        $this->assertSame('2026-10-15', $member->fresh()->left_on->toDateString());
        Livewire::test(MemberForm::class, ['member' => $member->fresh()])->set('status', 'actif')->call('save')->assertHasNoErrors();
        $this->assertNull($member->fresh()->left_on);
    }

    public function test_a_removed_member_loses_access_and_can_be_restored_from_the_list(): void
    {
        $user = $this->account(UserRole::Choriste, ['last_name' => 'Retirable']);
        Livewire::test(MembersIndex::class)->call('delete', $user->member_id)->assertHasNoErrors();

        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));

        app(TenantContext::class)->set($this->admin->tenant_id);
        Livewire::actingAs($this->admin)->test(MembersIndex::class)->assertDontSee('Retirable')
            ->set('status', MembersIndex::REMOVED)->assertSee('Retirable')->assertSee('Rétablir la fiche')
            ->call('restore', $user->member_id)->assertDispatched('toast');
        $this->assertNotNull(Member::find($user->member_id));
    }

    private function rhythm(): RehearsalRhythm
    {
        return RehearsalRhythm::create(['choir_id' => Choir::query()->value('id'), 'name' => 'Vendredi', 'weekday' => 5, 'starts_at' => '18:00', 'ends_at' => '20:00', 'venue' => 'Paroisse', 'effective_from' => '2026-10-01', 'is_active' => true]);
    }

    public function test_a_moved_or_deleted_weekly_rehearsal_is_not_planned_again(): void
    {
        $this->rhythm();
        $plan = fn () => app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-10-16'), CarbonImmutable::parse('2026-10-30'));
        $this->assertSame(3, $plan());
        [$moved, $later, $deleted] = Rehearsal::orderBy('date')->get()->all();

        $moved->update(['date' => '2026-10-17']);
        $later->update(['starts_at' => '19:00']);
        Livewire::test(RehearsalsIndex::class)->call('delete', $deleted->id)->assertHasNoErrors();

        $this->assertSame(0, $plan());
        $this->assertSame(EventStatus::Annulee, $deleted->fresh()->status);
    }

    public function test_a_rehearsal_with_attendance_cannot_be_deleted(): void
    {
        $rehearsal = Rehearsal::factory()->create(['date' => '2026-10-10']);
        RehearsalAttendance::create(['rehearsal_id' => $rehearsal->id, 'member_id' => $this->member()->id, 'status' => 'present']);
        Livewire::test(RehearsalsIndex::class)->call('delete', $rehearsal->id)->assertHasErrors('operation');
        $this->assertModelExists($rehearsal);
    }

    public function test_attendance_cannot_be_finalised_before_the_event(): void
    {
        $this->member();
        $rehearsal = Rehearsal::factory()->create(['date' => '2026-10-20', 'status' => 'planifiee']);
        Livewire::test(Sheet::class)->set('eventType', 'rehearsal')->set('eventId', $rehearsal->id)->call('markAllPresent')->call('finalize')->assertStatus(422);
        $this->assertNull($rehearsal->fresh()->attendance_finalized_at);
    }

    public function test_a_rehearsal_moved_after_its_reminder_is_announced_again(): void
    {
        Notification::fake();
        $user = $this->account(UserRole::Choriste, ['email' => null, 'notify_sms' => false]);
        $rehearsal = Rehearsal::factory()->create(['choir_id' => null, 'date' => '2026-10-17', 'starts_at' => '18:00', 'status' => 'planifiee', 'is_special' => false]);
        $dispatcher = app(ReminderDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatchForRehearsal($rehearsal)['sent']);
        $this->assertSame(0, $dispatcher->dispatchForRehearsal($rehearsal->fresh())['sent']);

        $rehearsal->update(['starts_at' => '19:30']);
        $this->assertSame(1, $dispatcher->dispatchForRehearsal($rehearsal->fresh())['sent']);
        $this->assertStringContainsString('19:30', Reminder::where('member_id', $user->member_id)->firstOrFail()->subject);
    }

    public function test_a_loaned_instrument_stays_in_the_inventory_and_a_removed_one_never_blocks_reminders(): void
    {
        $user = $this->account(UserRole::Choriste);
        $instrument = Instrument::factory()->create(['quantity' => 2]);
        InstrumentMovement::create(['instrument_id' => $instrument->id, 'type' => 'pret', 'quantity' => 1, 'moved_on' => today(), 'responsible_id' => $user->member_id, 'expected_return_on' => today()->addDays(2)]);
        Livewire::test(InstrumentsIndex::class)->call('delete', $instrument->id)->assertHasErrors('operation');

        // Records removed before this rule must not stop the other reminders nor the notebook.
        Instrument::query()->whereKey($instrument->id)->toBase()->update(['deleted_at' => now()]);
        app(PlatformReminderDispatcher::class)->dispatchAll();
        $this->assertCount(0, app(PersonalNotebook::class)->for($user->member)['tasks']);
    }

    public function test_correspondence_notes_and_processing_dates_are_recorded_from_the_form(): void
    {
        $entry = Correspondence::factory()->create(['status' => 'recu', 'processed_at' => null, 'closed_at' => null, 'assigned_to' => null, 'recipient_member_id' => null]);
        Livewire::test(CorrespondenceForm::class, ['correspondence' => $entry])->set('notes', 'Réponse attendue')->set('status', 'traite')->call('save')->assertHasNoErrors();
        $this->assertSame('Réponse attendue', $entry->fresh()->notes);
        $this->assertNotNull($entry->fresh()->processed_at);
    }

    public function test_two_seasons_with_the_same_name_give_a_clear_message(): void
    {
        foreach (['Avent audit', 'Avent  Audit'] as $index => $name) {
            $screen = Livewire::test(SeasonForm::class)->set('name', $name)->call('save');
            $index === 0 ? $screen->assertHasNoErrors() : $screen->assertHasErrors('name');
        }
    }

    public function test_the_default_year_is_the_one_in_progress(): void
    {
        foreach ([2026, 2027] as $year) {
            ManagementYear::create(['type' => 'pastorale', 'label' => $year.'-'.($year + 1), 'starts_on' => $year.'-09-01', 'ends_on' => ($year + 1).'-08-31', 'is_active' => true]);
        }
        $this->travelTo('2027-10-01 10:00:00');
        $this->assertSame('2027-2028', app(ManagementYearContext::class)->selected()->label);
    }

    public function test_the_password_form_does_not_reveal_who_has_an_account(): void
    {
        config(['mail.delivery_enabled' => true]);
        Notification::fake();
        auth()->logout();
        $this->post('/forgot-password', ['email' => 'inconnu@example.test'])->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));
    }

    public function test_a_refused_action_explains_itself(): void
    {
        $this->app['router']->get('/_test/refus', fn () => abort(422, 'Rouvrez la fiche de présence.'));
        $this->get('/_test/refus')->assertStatus(422)->assertSee('data-error-message', false)->assertSee('Rouvrez la fiche de présence.');
    }
}
