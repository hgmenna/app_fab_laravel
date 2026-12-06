<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table): void {
            $table->boolean('registration_selects_slot')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
        if (Schema::hasTable('tournament_regulation_audits')) {
            DB::table('tournament_regulation_audits')->where('operation', 'create')->whereNotNull('user_id')
                ->orderBy('id')->get(['tournament_id', 'user_id'])->each(function ($audit): void {
                    DB::table('tournaments')->where('id', $audit->tournament_id)->whereNull('created_by')
                        ->update(['created_by' => $audit->user_id]);
                });
        }
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('registration_selects_slot');
        });
    }
};
