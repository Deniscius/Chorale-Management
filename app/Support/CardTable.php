<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Column names read by the phone layout, where each table row becomes a card. */
class CardTable
{
    /**
     * @param  list<string>  $labels
     * @param  int  $title  One-based column that identifies the row.
     */
    public static function attributes(array $labels, int $title = 1): HtmlString
    {
        $style = collect($labels)->map(fn (string $label, int $index) => '--col-'.($index + 1).':'
            .json_encode(strip_tags($label), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode(';');

        return new HtmlString('data-title-column="'.$title.'" style="'.e($style).'"');
    }
}
