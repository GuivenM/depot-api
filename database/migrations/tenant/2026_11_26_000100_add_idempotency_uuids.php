<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identifiants d'idempotence (facultatifs) pour les opérations que l'app mobile peut renvoyer
 * après une coupure : un renvoi avec le même uuid ne rejoue rien, il rend le résultat déjà enregistré.
 * Les ventes, achats et règlements en avaient déjà un.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['stock_movements', 'expenses', 'container_movements'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->uuid('uuid')->nullable()->unique();
            });
        }

        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->uuid('open_uuid')->nullable()->unique();
            $t->uuid('close_uuid')->nullable()->unique();
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'expenses', 'container_movements'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['uuid']);
                $t->dropColumn('uuid');
            });
        }

        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->dropUnique(['open_uuid']);
            $t->dropUnique(['close_uuid']);
            $t->dropColumn(['open_uuid', 'close_uuid']);
        });
    }
};
