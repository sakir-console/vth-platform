<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Abilities granted to API tokens. Browser sessions are not restricted by
 * abilities; forced password changes are enforced by middleware instead.
 */
enum TokenAbility: string
{
    case AccountRead = 'account:read';
    case AccountUpdate = 'account:update';
    case AccountPassword = 'account:password';
    case TokensManage = 'tokens:manage';

    /**
     * @return list<string>
     */
    public static function standard(): array
    {
        return [self::AccountRead->value, self::AccountUpdate->value, self::AccountPassword->value, self::TokensManage->value];
    }

    /**
     * Abilities while the account must change its password first.
     *
     * @return list<string>
     */
    public static function passwordChangeOnly(): array
    {
        return [self::AccountRead->value, self::AccountPassword->value];
    }
}
