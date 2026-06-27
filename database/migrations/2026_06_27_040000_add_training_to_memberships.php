<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records what a member is enrolled in when staff add them (W-5):
 * martial arts vs basic gym fitness, plus the specific discipline when it is a
 * martial art. `discipline` stays null for gym-fitness members.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->enum('training_type', ['martial_arts', 'gym_fitness'])
                ->default('gym_fitness')
                ->after('plan_name');
            $table->string('discipline')->nullable()->after('training_type');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn(['training_type', 'discipline']);
        });
    }
};
