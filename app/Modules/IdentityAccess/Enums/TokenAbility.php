<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Abilities granted to API tokens. Browser sessions are not restricted by
 * abilities; forced password changes are enforced by middleware instead.
 *
 * Abilities limit what a token may be used for; the account's own
 * permissions are always checked as well. A token keeps the abilities it was
 * issued with: when a client needs a newly requestable ability (for example
 * after the account becomes a Global Admin or Institute Admin), it issues a
 * new token.
 */
enum TokenAbility: string
{
    case AccountRead = 'account:read';
    case AccountUpdate = 'account:update';
    case AccountPassword = 'account:password';
    case TokensManage = 'tokens:manage';
    case InstituteApplicationsRead = 'institute-applications:read';
    case InstituteApplicationsWrite = 'institute-applications:write';
    case InstructorApplicationsRead = 'instructor-applications:read';
    case InstructorApplicationsWrite = 'instructor-applications:write';
    case GuardianRead = 'guardian:read';
    case GuardianWrite = 'guardian:write';
    case InstituteRead = 'institute:read';
    case InstituteWrite = 'institute:write';
    case PlatformRead = 'platform:read';
    case PlatformWrite = 'platform:write';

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

    /**
     * Abilities a client may request in addition to the standard ones.
     *
     * @return list<self>
     */
    public static function requestable(): array
    {
        return [
            self::InstituteApplicationsRead,
            self::InstituteApplicationsWrite,
            self::InstructorApplicationsRead,
            self::InstructorApplicationsWrite,
            self::GuardianRead,
            self::GuardianWrite,
            self::InstituteRead,
            self::InstituteWrite,
            self::PlatformRead,
            self::PlatformWrite,
        ];
    }

    /**
     * Platform abilities are only granted to accounts holding a platform role
     * when the token is issued.
     */
    public function requiresPlatformRole(): bool
    {
        return $this === self::PlatformRead || $this === self::PlatformWrite;
    }
}
