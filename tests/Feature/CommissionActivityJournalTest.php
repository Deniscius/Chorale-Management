<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Activities\Form;
use App\Livewire\Commissions\ActivityJournal;
use App\Models\Activity;
use App\Models\ChoirCommission;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ActivityReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class CommissionActivityJournalTest extends TestCase
{
    use RefreshDatabase;

    private function commission(User $leader, string $name = 'Instruments'): ChoirCommission
    {
        return ChoirCommission::create(['name' => $name, 'name_key' => mb_strtolower($name), 'kind' => 'permanent',
            'mission' => 'Organiser et rendre compte des actions', 'starts_on' => today()->subYear(), 'module_key' => 'instruments', 'leader_id' => $leader->id]);
    }

    public function test_commission_leader_records_a_completed_activity_with_exact_costs_without_posting_accounting(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->call('create')->set('title', 'Réparation des instruments')->set('performedOn', today()->subDay()->toDateString())
            ->set('outcomes', 'Deux instruments remis en état')->set('participants', 'Trois membres de la commission')
            ->set('budget', '100.00')->set('items', [
                ['kind' => 'expense', 'label' => 'Pièces', 'amount' => '10.10', 'reference' => 'FACT-1'],
                ['kind' => 'expense', 'label' => 'Transport', 'amount' => '20.20', 'reference' => ''],
                ['kind' => 'receipt', 'label' => 'Participation', 'amount' => '40.40', 'reference' => 'REC-1'],
            ])->call('save')->assertHasNoErrors()->assertSet('showForm', false);
        $activity = Activity::sole();
        $this->assertSame($commission->id, $activity->choir_commission_id);
        $this->assertSame('terminee', $activity->status->value);
        $this->assertSame('30.30', $activity->budget_spent);
        $this->assertSame(4040, ActivityReview::receipts($activity));
        $this->assertDatabaseCount('transactions', 0);
        $this->actingAs($leader)->get(route('reports.commission', $commission))->assertOk()
            ->assertSee('Deux instruments remis en état')->assertSee('FACT-1')->assertSee('Trois membres de la commission')
            ->assertSee('30,30')->assertSee('40,40');
    }

    public function test_existing_costs_and_schedule_are_preserved_when_completing_a_legacy_activity(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $activity = Activity::factory()->create(['choir_commission_id' => $commission->id, 'status' => 'terminee',
            'starts_at' => today()->subDays(2)->setTime(18, 0), 'ends_at' => today()->subDays(2)->setTime(20, 0), 'budget_spent' => '1500.25']);
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->call('edit', $activity->id)->assertSet('items.0.amount', '1500.25')
            ->set('performedOn', today()->subDay()->toDateString())->set('outcomes', 'Bilan complété')->call('save')->assertHasNoErrors();
        $activity->refresh();
        $this->assertSame('1500.25', $activity->budget_spent);
        $this->assertSame('18:00', $activity->starts_at->format('H:i'));
        $this->assertSame('20:00', $activity->ends_at->format('H:i'));
        $this->assertTrue($activity->starts_at->isSameDay(today()->subDay()));
    }

    public function test_other_commission_records_and_revoked_responsibilities_cannot_be_used(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $other = $this->commission(User::factory()->create(), 'Liturgie');
        $activity = Activity::factory()->create(['choir_commission_id' => $other->id, 'status' => 'terminee']);
        $this->actingAs($leader)->get(route('commissions.activities', $other))->assertForbidden();
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])->call('edit', $activity->id)->assertNotFound();
        $component = Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])->call('create');
        $commission->update(['leader_id' => null]);
        $component->call('save')->assertForbidden();
        $this->assertDatabaseCount('activities', 1);
    }

    public function test_a_planned_activity_can_be_completed_without_creating_a_duplicate(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $activity = Activity::factory()->create(['choir_commission_id' => $commission->id, 'status' => 'planifiee', 'starts_at' => today()->subDay()]);
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->set('existingId', (string) $activity->id)->call('useExisting')
            ->set('outcomes', 'Activité réalisée et clôturée')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('activities', 1);
        $this->assertSame('terminee', $activity->fresh()->status->value);
    }

    public function test_future_activities_negative_amounts_and_extra_financial_fields_are_rejected(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->call('create')->set('title', 'Action prévue')->set('performedOn', today()->addDay()->toDateString())
            ->set('outcomes', 'Pas encore réalisé')->set('items', [['kind' => 'expense', 'label' => 'Coût', 'amount' => '-10', 'reference' => '', 'tenant_id' => 999]])
            ->call('save')->assertHasErrors(['performedOn', 'items.0', 'items.0.amount']);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_commission_report_excludes_plans_other_commissions_and_unvalidated_accounting_without_double_counting(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $own = Activity::factory()->create(['choir_commission_id' => $commission->id, 'status' => 'terminee', 'starts_at' => today()->subDay(), 'budget_spent' => '100', 'report' => 'Résultat propre']);
        Activity::factory()->create(['choir_commission_id' => $commission->id, 'title' => 'Projet encore prévu', 'status' => 'planifiee', 'starts_at' => today()]);
        Activity::factory()->create(['choir_commission_id' => $commission->id, 'title' => 'Action annulée', 'status' => 'annulee', 'starts_at' => today()]);
        Activity::factory()->create(['title' => 'Autre commission confidentielle', 'status' => 'terminee', 'starts_at' => today()]);
        Transaction::factory()->create(['activity_id' => $own->id, 'type' => 'depense', 'amount' => 75, 'status' => 'validee']);
        Transaction::factory()->create(['activity_id' => $own->id, 'type' => 'depense', 'amount' => 999, 'status' => 'brouillon']);
        $response = $this->actingAs($leader)->get(route('reports.commission', $commission))->assertOk()->assertSee('Résultat propre')
            ->assertDontSee('Projet encore prévu')->assertDontSee('Action annulée')->assertDontSee('Autre commission confidentielle');
        $this->assertSame(10000, $response->viewData('summary')['expenses']);
        $this->assertSame(7500, $response->viewData('summary')['accounted_expenses']);
    }

    public function test_general_activity_form_cannot_overwrite_costs_from_the_detailed_review(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $commission = $this->commission($admin);
        $activity = Activity::factory()->create(['choir_commission_id' => $commission->id, 'status' => 'terminee',
            'budget_spent' => '12500.50', 'review_data' => ['participants' => '', 'items' => [
                ['kind' => 'expense', 'label' => 'Coût détaillé', 'amount' => '12500.50', 'reference' => ''],
            ]]]);
        Livewire::actingAs($admin)->test(Form::class, ['activity' => $activity])
            ->set('budget_spent', '0')->call('save')->assertHasNoErrors();
        $this->assertSame('12500.50', $activity->fresh()->budget_spent);
    }

    public function test_report_period_is_validated_and_old_activities_remain_available(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $past = today()->subYears(2);
        Activity::factory()->create(['choir_commission_id' => $commission->id, 'title' => 'Ancien bilan', 'status' => 'terminee', 'starts_at' => $past]);
        $this->actingAs($leader)->get(route('reports.commission', $commission))->assertOk()->assertDontSee('Ancien bilan');
        $this->get(route('reports.commission', [$commission, 'from' => $past->copy()->startOfYear()->toDateString(), 'to' => $past->copy()->endOfYear()->toDateString()]))->assertOk()->assertSee('Ancien bilan');
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])->set('from', today()->toDateString())
            ->set('to', today()->subDay()->toDateString())->call('applyFilters')->assertHasErrors('to');
    }
}
