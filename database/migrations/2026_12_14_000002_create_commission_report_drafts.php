<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_report_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('choir_commission_id')->index()->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->json('sections');
            $table->unsignedTinyInteger('writing_pages')->default(0);
            $table->string('writing_title', 120)->default('Notes complémentaires');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'choir_commission_id', 'period_start', 'period_end'], 'commission_report_drafts_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_report_drafts');
    }
};
