<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_registrations', function (Blueprint $table): void {
            $table->string('team_name')->nullable();
            $table->json('reserve_player_ids')->nullable();
        });
        Schema::create('team_competitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_modality_id')->unique()->constrained()->cascadeOnDelete();
            $table->uuid('public_slug')->unique();
            $table->boolean('is_public')->default(false);
            $table->json('state');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_competitions');
        Schema::table('tournament_registrations', fn (Blueprint $table) => $table->dropColumn(['team_name', 'reserve_player_ids']));
    }
};
