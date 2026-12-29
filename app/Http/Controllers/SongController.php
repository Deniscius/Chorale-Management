<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\VoiceResource;
use App\Models\Work;
use App\Services\VoiceSpaceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Everything a chorister needs to learn one song. */
final class SongController extends Controller
{
    private const UPCOMING = ['planifiee', 'en_cours', 'reportee'];

    public function __invoke(Request $request, Work $work, VoiceSpaceAccess $access): View
    {
        $user = $request->user();
        $manager = $access->isManager($user);
        $voice = $user->loadMissing('member')->member?->voice;
        // A chorister hears only the recordings of their own voice, as in « Mon pupitre ».
        $recordings = $manager || $voice
            ? VoiceResource::query()->where('work_id', $work->id)
                ->unless($manager, fn ($query) => $query->where('voice', $voice->value))
                ->latest()->get()->sortBy(fn (VoiceResource $item) => $item->voice === $voice ? 0 : 1)->values()
            : collect();

        $rehearsals = $work->rehearsals()->whereIn('status', self::UPCOMING)
            ->whereDate('date', '>=', now()->toDateString())->reorder('date')->limit(5)->get()
            ->map(fn ($item) => ['at' => $item->date, 'title' => 'Répétition', 'time' => $item->timeRange(), 'venue' => $item->venue, 'note' => $item->pivot->focus ?: $item->pivot->notes]);
        $performances = $work->performances()->whereIn('status', self::UPCOMING)
            ->where('scheduled_at', '>=', now())->reorder('scheduled_at')->limit(5)->get()
            ->map(fn ($item) => ['at' => $item->scheduled_at, 'title' => $item->title, 'time' => $item->scheduled_at->format('H:i'), 'venue' => $item->venue, 'note' => $item->pivot->notes]);

        return view('works.show', [
            'work' => $work->loadMissing('season:id,tenant_id,name'),
            'score' => $work->score_document_id
                ? Document::query()->readable($user)->find($work->score_document_id)
                : null,
            'recordings' => $recordings,
            'dates' => $rehearsals->concat($performances)->sortBy('at')->take(5)->values(),
            'manager' => $manager,
            'voice' => $voice,
        ]);
    }
}
