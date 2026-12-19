<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every item in a lesson (material, quiz, assignment, meeting, game) shares one
 * order, so a teacher can put a game before a reading. Existing lessons are
 * numbered in the order students saw them: materials, assessments, meetings, games.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_meetings', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        $sources = [
            ['course_content_items', ['sort_order', 'id']],
            ['quizzes', ['sort_order', 'id']],
            ['assignments', ['sort_order', 'id']],
            ['course_meetings', ['scheduled_at', 'id']],
            ['course_games', ['sort_order', 'id']],
        ];

        $sessionIds = collect($sources)
            ->flatMap(fn (array $source) => DB::table($source[0])->whereNotNull('session_id')->pluck('session_id'))
            ->unique();

        foreach ($sessionIds as $sessionId) {
            $position = 0;

            foreach ($sources as [$table, $orderBy]) {
                $ids = DB::table($table)->where('session_id', $sessionId)
                    ->orderBy($orderBy[0])->orderBy($orderBy[1])
                    ->pluck('id');

                foreach ($ids as $id) {
                    DB::table($table)->where('id', $id)->update(['sort_order' => $position++]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('course_meetings', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
