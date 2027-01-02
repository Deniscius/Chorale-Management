@props(['id', 'values' => []])
<datalist id="{{ $id }}">@foreach($values as $value)<option value="{{ $value }}"></option>@endforeach</datalist>
