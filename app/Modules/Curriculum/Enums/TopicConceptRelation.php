<?php

namespace App\Modules\Curriculum\Enums;

/**
 * How a topic uses a concept of its version.
 */
enum TopicConceptRelation: string
{
    case Introduces = 'introduces';
    case Practises = 'practises';
}
