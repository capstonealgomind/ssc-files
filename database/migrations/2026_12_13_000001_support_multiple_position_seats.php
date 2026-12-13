<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->unsignedTinyInteger('seats')->default(1);
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->unique(['user_id', 'election_id', 'candidate_id']);
            $table->dropUnique(['user_id', 'election_id', 'position_id']);
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->unique(['user_id', 'election_id', 'position_id']);
            $table->dropUnique(['user_id', 'election_id', 'candidate_id']);
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('seats');
        });
    }
};
