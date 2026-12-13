<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('graduation')->nullable();
        });
        Schema::table('official_student_records', fn (Blueprint $table) => $table->json('outgoing_academics')->nullable());
    }

    public function down(): void
    {
        Schema::table('official_student_records', fn (Blueprint $table) => $table->dropColumn('outgoing_academics'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('graduation'));
    }
};
