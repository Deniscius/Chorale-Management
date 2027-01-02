<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;

/** Propose ce que la chorale a déjà saisi : un lieu ou un compositeur ne s'écrit qu'une fois. */
trait SuggestsPastValues
{
    /**
     * @param  class-string<Model>  $model
     * @return list<string>
     */
    protected function pastValues(string $model, string $column): array
    {
        return $model::query()->whereNotNull($column)->where($column, '!=', '')
            ->select($column)->distinct()->orderBy($column)->limit(50)->pluck($column)->all();
    }
}
