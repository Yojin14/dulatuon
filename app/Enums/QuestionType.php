<?php

namespace App\Enums;

/**
 * How a quiz question is answered. Matching type counts one answer per pair and
 * fill in the blank one per blank; the others count one answer each.
 */
enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case TrueFalse = 'true_false';
    case Identification = 'identification';
    case Matching = 'matching';
    case FillBlank = 'fill_blank';
}
