<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Livewire\Rehearsals\Index;
use App\Models\Rehearsal;
use App\Models\User;
use App\Services\RehearsalRhythmSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RehearsalListDefaultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(9, 0));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
    }

    public function test_default_list_shows_only_upcoming_planned_sessions_in_date_and_time_order(): void
    {
        $later = Rehearsal::factory()->create(['date' => '2026-12-15', 'starts_at' => '19:00', 'status' => 'planifiee']);
        $evening = Rehearsal::factory()->create(['date' => '2026-12-09', 'starts_at' => '19:00', 'status' => 'planifiee']);
        $morning = Rehearsal::factory()->create(['date' => '2026-12-09', 'starts_at' => '10:00', 'status' => 'planifiee']);
        Rehearsal::factory()->create(['date' => '2026-12-07', 'status' => 'planifiee']);
        Rehearsal::factory()->create([
            'date' => '2026-12-09', 'status' => 'annulee',
            'notes' => RehearsalRhythmSynchronizer::RESCHEDULED_NOTE,
        ]);

        $page = Livewire::test(Index::class)->assertSet('period', 'avenir')->assertSet('status', 'planifiee');

        $this->assertSame([$morning->id, $evening->id, $later->id], $page->get('rehearsals')->getCollection()->modelKeys());
        $this->assertSame(3, $page->get('stats')['avenir']);
    }

    public function test_cancelled_sessions_remain_available_in_the_status_filter(): void
    {
        $cancelled = Rehearsal::factory()->create([
            'date' => '2026-12-09', 'status' => EventStatus::Annulee,
            'notes' => RehearsalRhythmSynchronizer::RESCHEDULED_NOTE,
        ]);
        Rehearsal::factory()->create(['date' => '2026-12-09', 'status' => 'planifiee']);

        $page = Livewire::test(Index::class)->set('status', 'annulee');

        $this->assertSame([$cancelled->id], $page->get('rehearsals')->getCollection()->modelKeys());
        $this->assertNotNull($cancelled->fresh());
    }

    public function test_explicit_all_filters_in_the_url_show_past_and_cancelled_sessions(): void
    {
        $past = Rehearsal::factory()->create(['date' => '2026-12-01', 'status' => 'terminee']);
        $cancelled = Rehearsal::factory()->create(['date' => '2026-12-09', 'status' => 'annulee']);

        $page = Livewire::withQueryParams(['periode' => '', 'statut' => ''])->test(Index::class);

        $this->assertSame([$cancelled->id, $past->id], $page->get('rehearsals')->getCollection()->modelKeys());
        $page->call('resetFilters')->assertSet('period', 'avenir')->assertSet('status', 'planifiee');
        $this->assertSame(0, $page->get('rehearsals')->total());
    }
}
