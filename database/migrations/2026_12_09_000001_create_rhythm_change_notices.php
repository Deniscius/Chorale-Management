<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rhythm_change_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('choir_id');
            $table->unsignedBigInteger('member_id');
            $table->uuid('change_id');
            $table->uuid('notification_id')->unique();
            $table->json('payload');
            $table->string('application_status', 20)->default('pending');
            $table->timestamp('application_sent_at')->nullable();
            $table->string('email_status', 20)->default('pending');
            $table->timestamp('email_sent_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'change_id', 'member_id'], 'rhythm_notice_recipient_unique');
            $table->index(['tenant_id', 'application_status', 'email_status'], 'rhythm_notice_pending_index');
            $table->index(['tenant_id', 'email_status'], 'rhythm_notice_email_index');
            $table->index('member_id');
            $table->index('choir_id');
            $table->foreign(['tenant_id', 'choir_id'], 'rhythm_notice_choir_fk')->references(['tenant_id', 'id'])->on('choirs')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'member_id'], 'rhythm_notice_member_fk')->references(['tenant_id', 'id'])->on('members')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rhythm_change_notices');
    }
};
