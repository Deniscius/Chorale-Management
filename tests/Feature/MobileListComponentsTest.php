<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class MobileListComponentsTest extends TestCase
{
    public function test_table_exposes_escaped_labels_and_the_title_column_for_cards(): void
    {
        $html = Blade::render('<x-data-table :headers="$headers"><tr><td>1</td></tr></x-data-table>', [
            'headers' => [['label' => 'Date'], ['label' => 'Chef "d\'ensemble"', 'primary' => true]],
        ]);

        $this->assertStringContainsString('data-title-column="2"', $html);
        $this->assertStringContainsString('--col-1:&quot;Date&quot;', $html);
        $this->assertStringContainsString('--col-2:&quot;Chef \&quot;d&#039;ensemble\&quot;&quot;', $html);
    }

    public function test_first_column_is_the_default_title(): void
    {
        $html = Blade::render('<x-data-table :headers="$headers" />', ['headers' => [['label' => 'Nom'], ['label' => 'Voix']]]);

        $this->assertStringContainsString('data-title-column="1"', $html);
    }

    public function test_secondary_actions_fold_only_when_there_are_several_beside_a_main_action(): void
    {
        $header = fn (string $actions) => Blade::render('<x-page-header title="Liste"><x-slot name="actions">'.$actions.'</x-slot></x-page-header>');
        $main = '<a class="btn btn-primary">Ajouter</a>';
        $secondary = '<a class="btn btn-secondary">Autre</a>';

        $this->assertStringContainsString('Autres actions', $header($main.$secondary.$secondary));
        $this->assertStringNotContainsString('Autres actions', $header($main.$secondary));
        $this->assertStringNotContainsString('Autres actions', $header($secondary.$secondary));
    }
}
