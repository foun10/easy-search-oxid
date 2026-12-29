<?php
declare(strict_types=1);

namespace foun10\EasySearch\Command;

/**
 * What a console command reports back to the shell.
 *
 * Symfony has constants for this, but only since 5.1 - and OXID 6.2 to 6.4 ship
 * the console component in version 3.4.
 */
final class ExitCode
{
    public const SUCCESS = 0;
    public const FAILURE = 1;
}
