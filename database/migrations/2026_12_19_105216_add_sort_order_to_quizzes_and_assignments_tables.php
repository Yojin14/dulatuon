<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quizzes and assignments share one order inside a lesson. Existing lessons keep
 * the order they showed before: quizzes first, then assignments, oldest first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        $sessionIds = DB::table('quizzes')->whereNotNull('session_id')->pluck('session_id')
            ->merge(DB::table('assignments')->whereNotNull('session_id')->pluck('session_id'))
            ->unique();

        foreach ($sessionIds as $sessionId) {
            $order = 0;

            foreach (DB::table('quizzes')->where('session_id', $sessionId)->orderBy('id')->pluck('id') as $id) {
                DB::table('quizzes')->where('id', $id)->update(['sort_order' => $order++]);
            }

            foreach (DB::table('assignments')->where('session_id', $sessionId)->orderBy('id')->pluck('id') as $id) {
                DB::table('assignments')->where('id', $id)->update(['sort_order' => $order++]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
