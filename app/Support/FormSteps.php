<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Alpine wiring for long forms split into steps on phones. */
class FormSteps
{
    public static function attributes(bool $editing): HtmlString
    {
        return new HtmlString('x-data="formSteps('.($editing ? 'true' : 'false').')" :class="{ \'can-save\': last || editing }"'
            .' @submit="submitted = true" @keydown.enter="enter($event)" @invalid.capture="reveal($event.target)"');
    }
}
