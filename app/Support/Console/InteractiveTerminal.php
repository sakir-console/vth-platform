<?php

namespace App\Support\Console;

/**
 * Whether console output goes to an interactive terminal rather than a pipe,
 * a file or a CI log. Commands that show a secret once refuse otherwise.
 */
class InteractiveTerminal
{
    public function isInteractive(): bool
    {
        return defined('STDOUT') && stream_isatty(STDOUT) && defined('STDIN') && stream_isatty(STDIN);
    }
}
