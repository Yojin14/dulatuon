<?php

namespace App\Enums;

/**
 * What a quiz is for. A course has at most one pre-test and one post-test; they sit
 * outside the lessons, as gates before and after the course.
 */
enum QuizRole: string
{
    case Quiz = 'quiz';
    case Pretest = 'pretest';
    case Posttest = 'posttest';
}
