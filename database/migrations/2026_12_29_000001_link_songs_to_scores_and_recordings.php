<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table): void {
            $table->foreignId('score_document_id')->nullable()->index()->constrained('documents')->nullOnDelete();
        });
        Schema::table('voice_resources', function (Blueprint $table): void {
            $table->foreignId('work_id')->nullable()->index()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['voice_resources' => 'work_id', 'works' => 'score_document_id'] as $name => $column) {
            Schema::table($name, function (Blueprint $table) use ($column): void {
                $table->dropForeign([$column]);
                $table->dropIndex([$column]);
                $table->dropColumn($column);
            });
        }
    }
};
