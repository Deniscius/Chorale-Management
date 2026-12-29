<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The delivery journal also records "cancelled" and "takes place after all" messages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table): void {
            $table->string('kind', 20)->default('rappel');
            $table->dropUnique('reminders_unique_destinataire');
            $table->unique(['tenant_id', 'rehearsal_id', 'member_id', 'channel', 'kind'], 'reminders_unique_destinataire');
        });
    }

    public function down(): void
    {
        DB::table('reminders')->where('kind', '!=', 'rappel')->delete();
        Schema::table('reminders', function (Blueprint $table): void {
            $table->dropUnique('reminders_unique_destinataire');
            $table->unique(['tenant_id', 'rehearsal_id', 'member_id', 'channel'], 'reminders_unique_destinataire');
            $table->dropColumn('kind');
        });
    }
};
