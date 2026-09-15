<?php

namespace App\Modules\IdentityAccess\Identity;

use App\Modules\IdentityAccess\Enums\IdentityType;
use InvalidArgumentException;

/**
 * The input is not a well-formed identifier of the expected type. This says
 * nothing about whether an account exists, so it may be reported directly.
 */
final class InvalidIdentifier extends InvalidArgumentException
{
    public function __construct(public readonly ?IdentityType $type)
    {
        parent::__construct('The identifier is not in a valid format.');
    }
}
