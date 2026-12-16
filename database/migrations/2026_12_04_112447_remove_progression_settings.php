<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('is_progressive');
        });

        Schema::table('course_modules', function (Blueprint $table) {
            $table->dropColumn('follows_progression');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('is_progressive')->default(false)->after('is_locked');
        });

        Schema::table('course_modules', function (Blueprint $table) {
            $table->boolean('follows_progression')->default(true)->after('difficulty');
        });
    }
};
