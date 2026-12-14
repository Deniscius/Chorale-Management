<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Commissions\ActivityJournal;
use App\Models\ChoirCommission;
use App\Models\CommissionReportDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class CommissionReportSectionsTest extends TestCase
{
    use RefreshDatabase;

    private function commission(User $leader, string $name = 'Liturgie'): ChoirCommission
    {
        return ChoirCommission::create(['name' => $name, 'name_key' => Str::slug($name), 'kind' => 'permanent',
            'mission' => 'Préparer les actions de la commission', 'starts_on' => today()->subYear(), 'leader_id' => $leader->id]);
    }

    private function section(string $title, string $content = 'Actions menées et résultats obtenus'): array
    {
        return ['id' => (string) Str::uuid(), 'title' => $title, 'content' => $content, 'start_new_page' => false, 'ruled_lines' => 0];
    }

    public function test_rubrics_and_writing_pages_are_saved_and_printed_with_escaped_text(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $section = $this->section('Actions de formation', "Deux rencontres organisées.\n<script>alert('x')</script>");
        $section['ruled_lines'] = 3;
        $section['start_new_page'] = true;
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->set('reportSections', [$section])->set('writingPages', '2')->set('writingTitle', 'Observations de la commission')
            ->call('saveReportSections')->assertHasNoErrors()->assertSet('reportVersion', 1)->assertDispatched('report-rubrics-saved');
        $draft = CommissionReportDraft::sole();
        $this->assertSame($commission->id, $draft->choir_commission_id);
        $this->assertSame(2, $draft->writing_pages);
        $this->assertSame($leader->tenant_id, $draft->tenant_id);
        $response = $this->actingAs($leader)->get(route('reports.commission', $commission))->assertOk()
            ->assertSee('Actions de formation')->assertSee('Deux rencontres organisées.')
            ->assertSee('&lt;script&gt;', false)->assertDontSee("<script>alert('x')</script>", false)
            ->assertSee('Observations de la commission')->assertSee('Page pointillée 2')
            ->assertSee('report-new-page', false);
        $this->assertSame(47, substr_count($response->getContent(), 'class="writing-line"'));
    }

    public function test_rubrics_can_be_reordered_and_removed_without_losing_the_remaining_text(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission])
            ->set('reportSections', [$this->section('Première'), $this->section('Deuxième', 'Texte conservé')])
            ->call('moveReportSection', 1, -1)->assertSet('reportSections.0.title', 'Deuxième')
            ->call('removeReportSection', 1)->call('saveReportSections')->assertHasNoErrors();
        $this->assertSame('Texte conservé', CommissionReportDraft::sole()->sections[0]['content']);
        Livewire::test(ActivityJournal::class, ['commission' => $commission])->assertSet('reportSections.0.title', 'Deuxième');
    }

    public function test_rubrics_are_isolated_by_period_and_the_last_prepared_period_survives_a_new_day(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $component = Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission]);
        $from = $component->get('appliedFrom');
        $to = $component->get('appliedTo');
        $component->set('reportSections', [$this->section('Bilan courant')])->call('saveReportSections')->assertHasNoErrors();
        $this->travel(1)->days();
        Livewire::test(ActivityJournal::class, ['commission' => $commission])->assertSet('appliedTo', $to)->assertSet('reportSections.0.title', 'Bilan courant');
        $oldFrom = today()->subYears(2)->startOfYear()->toDateString();
        $oldTo = today()->subYears(2)->endOfYear()->toDateString();
        $component->set('from', $oldFrom)->set('to', $oldTo)->call('applyFilters')
            ->assertSet('reportSections', [])->set('reportSections', [$this->section('Bilan ancien')])->call('saveReportSections')->assertHasNoErrors();
        $this->assertDatabaseCount('commission_report_drafts', 2);
        $this->get(route('reports.commission', [$commission, 'from' => $from, 'to' => $to]))->assertOk()->assertSee('Bilan courant')->assertDontSee('Bilan ancien');
        $this->get(route('reports.commission', [$commission, 'from' => $oldFrom, 'to' => $oldTo]))->assertOk()->assertSee('Bilan ancien')->assertDontSee('Bilan courant');
    }

    public function test_a_stale_editor_cannot_overwrite_another_responsibles_report(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $first = Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission]);
        $second = Livewire::test(ActivityJournal::class, ['commission' => $commission]);
        $first->set('reportSections', [$this->section('Texte déjà enregistré')])->call('saveReportSections')->assertHasNoErrors();
        $second->set('reportSections', [$this->section('Texte en cours de saisie')])->call('saveReportSections')->assertHasErrors('reportSections')
            ->assertSet('reportSections.0.title', 'Texte en cours de saisie');
        $this->assertSame('Texte déjà enregistré', CommissionReportDraft::sole()->sections[0]['title']);
    }

    public function test_report_sections_and_page_limits_are_validated_before_storage(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $commission = $this->commission($leader);
        $section = $this->section('Titre', '');
        $component = Livewire::actingAs($leader)->test(ActivityJournal::class, ['commission' => $commission]);
        $component->set('reportSections', [$section])->call('saveReportSections')->assertHasErrors('reportSections.0.content');
        $component->set('reportSections.0.ruled_lines', 3)->set('writingPages', '6')->call('saveReportSections')->assertHasErrors('writingPages');
        $component->set('writingPages', '0')->set('reportSections.0.ruled_lines', 13)->call('saveReportSections')->assertHasErrors('reportSections.0.ruled_lines');
        $this->assertDatabaseCount('commission_report_drafts', 0);
        $component->set('reportSections.0.ruled_lines', 3)->call('saveReportSections')->assertHasNoErrors();
        $this->assertSame(3, CommissionReportDraft::sole()->sections[0]['ruled_lines']);
    }

    public function test_only_the_assigned_commission_can_read_or_write_rubrics_and_revocation_takes_effect(): void
    {
        $leader = User::factory()->role(UserRole::Choriste)->create();
        $own = $this->commission($leader);
        $other = $this->commission(User::factory()->create(), 'Autre commission');
        CommissionReportDraft::create(['choir_commission_id' => $other->id, 'period_start' => today()->startOfYear(), 'period_end' => today(),
            'sections' => [$this->section('Texte confidentiel')]]);
        $this->actingAs($leader)->get(route('reports.commission', $own))->assertOk()->assertDontSee('Texte confidentiel');
        $this->get(route('reports.commission', $other))->assertForbidden();
        $component = Livewire::test(ActivityJournal::class, ['commission' => $own])->set('reportSections', [$this->section('Texte personnel')]);
        $own->update(['leader_id' => null]);
        $component->call('saveReportSections')->assertForbidden();
        $this->assertDatabaseCount('commission_report_drafts', 1);
    }
}
