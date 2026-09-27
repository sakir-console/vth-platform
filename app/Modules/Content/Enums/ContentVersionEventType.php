<?php

namespace App\Modules\Content\Enums;

/**
 * The append-only history entries of a lesson version.
 */
enum ContentVersionEventType: string
{
    case Created = 'created';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Published = 'published';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';
    case Discarded = 'discarded';
}
