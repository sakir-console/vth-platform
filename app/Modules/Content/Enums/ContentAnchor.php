<?php

namespace App\Modules\Content\Enums;

/**
 * Where a lesson is placed: under a topic (optionally an exercise) or under concepts.
 */
enum ContentAnchor: string
{
    case Topic = 'topic';
    case Concept = 'concept';
}
