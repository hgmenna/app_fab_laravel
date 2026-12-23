<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agrega cupo opcional por torneo y distingue la lista de espera de las plazas reservadas. */
return new class extends Migration
{
    /** Conserva los torneos existentes sin límite y registra el permiso específico de excepción. */
    public function up(): void
    {
        Schema::table('tournaments', fn (Blueprint $table) => $table->unsignedInteger('registration_capacity')->nullable());
        Schema::table('tournament_registrations', fn (Blueprint $table) => $table->boolean('is_waitlisted')->default(false));
        \Spatie\Permission\Models\Permission::findOrCreate('RegisterBeyondCapacityTournament', 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Revierte las columnas; conserva el permiso para no eliminar asignaciones de roles. */
    public function down(): void
    {
        Schema::table('tournament_registrations', fn (Blueprint $table) => $table->dropColumn('is_waitlisted'));
        Schema::table('tournaments', fn (Blueprint $table) => $table->dropColumn('registration_capacity'));
    }
};
