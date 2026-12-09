<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letterhead_templates', function (Blueprint $table): void {
            $table->string('footer_path')->nullable();
            // Existing active templates retain their approved header-only layout.
            $table->unsignedSmallInteger('footer_height_mm')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('letterhead_templates', fn (Blueprint $table) => $table->dropColumn(['footer_path', 'footer_height_mm']));
    }
};
