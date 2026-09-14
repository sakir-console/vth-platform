<?php

namespace App\Support\Web;

/**
 * Visual fixtures render approved interface states (for example each login
 * step) with sample data for visual and component tests. They are available
 * only when APP_ENV is exactly "local" or "testing", never in production.
 */
final class VisualFixtures
{
    /** Login states the fixture route may render. */
    public const LOGIN_STATES = ['phone', 'phone-error', 'loading', 'otp', 'otp-error', 'profile', 'welcome'];

    public static function enabled(): bool
    {
        return in_array(app()->environment(), ['local', 'testing'], true);
    }

    public static function loginStatePattern(): string
    {
        return implode('|', array_map(fn (string $state): string => preg_quote($state, '/'), self::LOGIN_STATES));
    }
}
