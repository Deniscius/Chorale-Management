@props(['footer' => null, 'widthMm' => 210])
@if($footer)
<div class="document-paper-footer" style="width:{{ $widthMm }}mm"><img class="document-letterfoot" src="{{ $footer }}" alt="Pied de page officiel de la chorale" style="display:block;width:100%;height:auto;object-fit:contain" /></div>
@endif
