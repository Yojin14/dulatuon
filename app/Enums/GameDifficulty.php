<?php

namespace App\Enums;

/**
 * How hard a game or a module is, shown as a tag. A module's difficulty is the
 * level its games are expected to match.
 */
enum GameDifficulty: string
{
    case Easy = 'easy';
    case Moderate = 'moderate';
    case Hard = 'hard';
}
