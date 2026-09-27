<?php

namespace App\Modules\Curriculum\Enums;

/**
 * The append-only history entries of a curriculum version.
 */
enum CurriculumVersionEventType: string
{
    case Created = 'created';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Published = 'published';
    case Superseded = 'superseded';
    case Discarded = 'discarded';
}
