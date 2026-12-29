<?php

declare(strict_types=1);

/**
 * Bootstrap for the unit suite.
 *
 * The module's own autoloader, plus stand-ins for the handful of framework
 * types the production code names in a signature. Everything reachable from
 * tests/Unit is otherwise free of OXID and of the database, which is what keeps
 * the suite fast enough to run on every keystroke.
 *
 * Each stub is a fallback, not an override: the guards autoload, so wherever
 * the real class can be resolved it wins and the stub is never loaded.
 */
require __DIR__ . '/../vendor/autoload.php';

if (!class_exists(\OxidEsales\Eshop\Application\Controller\Admin\AdminController::class)) {
    require __DIR__ . '/Stub/AdminController.php';
}

if (!class_exists(\OxidEsales\Eshop\Application\Controller\FrontendController::class)) {
    require __DIR__ . '/Stub/FrontendController.php';
}
