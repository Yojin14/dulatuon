<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('role', 20)->default('quiz')->after('status')->index();
        });

        DB::table('quizzes')->where('is_pretest', true)->update(['role' => 'pretest']);

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('is_pretest');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('is_pretest')->default(false)->after('status');
        });

        DB::table('quizzes')->where('role', 'pretest')->update(['is_pretest' => true]);

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
