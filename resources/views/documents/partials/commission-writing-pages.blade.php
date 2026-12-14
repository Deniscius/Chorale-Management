@for($pageNumber = 1; $pageNumber <= ($reportDraft?->writing_pages ?? 0); $pageNumber++)
<section class="page report-writing-page" aria-label="Page pointillée {{ $pageNumber }}">
    <x-document-letterhead :header="$header" :width-mm="$headerWidthMm" :identity="$identity" />
    <div class="report-writing-content">
        <h2>{{ $reportDraft->writing_title }}</h2>
        <p>{{ $commission->name }} · du {{ $from->format('d/m/Y') }} au {{ $to->format('d/m/Y') }} · Feuille {{ $pageNumber }} / {{ $reportDraft->writing_pages }}</p>
        <div class="writing-page-lines" aria-label="Espace pour écrire à la main">@for($line = 0; $line < 22; $line++)<div class="writing-line" aria-hidden="true"></div>@endfor</div>
    </div>
    <x-document-footer :footer="$footer" :width-mm="$footerWidthMm" />
</section>
@endfor
