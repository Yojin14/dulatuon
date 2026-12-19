<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quizzes mix question types: multiple choice, true or false, identification
 * (typed answer) and matching type. A matching question keeps its Column A
 * descriptions and answer key in `data`; its Column B terms are the options.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('question_type', 32)->default('multiple_choice')->change();
            $table->json('data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('data');
        });
    }
};
