<?php

namespace App\Modules\Content\Enums;

/**
 * The seven structured block types. Text is plain text only.
 */
enum BlockType: string
{
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case Steps = 'steps';
    case Example = 'example';
    case Image = 'image';
    case Audio = 'audio';
    case Callout = 'callout';
}
