<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The slot a generated session was created for, kept even when the session is moved. */
    public function up(): void
    {
        Schema::table('rehearsals', function (Blueprint $table): void {
            $table->date('rhythm_date')->nullable();
        });
        DB::table('rehearsals')->whereNotNull('rehearsal_rhythm_id')->update(['rhythm_date' => DB::raw('date')]);
    }

    public function down(): void
    {
        Schema::table('rehearsals', function (Blueprint $table): void {
            $table->dropColumn('rhythm_date');
        });
    }
};
