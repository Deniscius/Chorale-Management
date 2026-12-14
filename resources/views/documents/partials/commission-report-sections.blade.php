@if(!empty($reportDraft?->sections))
<section class="section"><h3>Rubriques de la commission</h3>
@foreach($reportDraft->sections as $section)
    <section class="report-custom-section {{ $section['start_new_page'] ? 'report-new-page' : '' }}">
        <h3>{{ $section['title'] }}</h3>
        @if(filled($section['content']))<div class="prose">{{ $section['content'] }}</div>@endif
        @if($section['ruled_lines'])<div class="section-writing-lines" aria-label="{{ $section['ruled_lines'] }} lignes pour compléter la rubrique à la main">@for($line = 0; $line < $section['ruled_lines']; $line++)<div class="writing-line" aria-hidden="true"></div>@endfor</div>@endif
    </section>
@endforeach
</section>
@endif
