<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * The sources' tests, run where Composer installed them: your project's autoloader, and these tests' own classes.
 */

foreach ([$GLOBALS['_composer_autoload_path'] ?? '', __DIR__ . '/../../../autoload.php', __DIR__ . '/../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        $loader = require $autoload;
        break;
    }
}
if (!isset($loader)) {
    fwrite(STDERR, "No Composer autoloader above " . __DIR__ . ": run composer install in your project first.\n");
    exit(1);
}
// Composer's proxy has already loaded it when PHPUnit runs: require answers the loader either way.
$loader = $loader instanceof Composer\Autoload\ClassLoader ? $loader : array_values(Composer\Autoload\ClassLoader::getRegisteredLoaders())[0];
$loader->addPsr4('LogicTapcraft\\Sources\\Tests\\', __DIR__);
