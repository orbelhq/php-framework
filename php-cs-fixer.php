<?php

declare(strict_types=1);

use Orbel\Console\ProjectCode;

/*
 * The style of every project, which `orbel check` applies to the code of the project it runs in: a project loads
 * this file and changes nothing in it.
 */
$folder = getcwd();

if ($folder === false) {
    throw new RuntimeException('PHP-CS-Fixer cannot read the folder that it runs in.');
}

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@PER-CS3x0' => true,
        '@PHP8x4Migration' => true,
        '@PHP8x4Migration:risky' => true,
        'declare_strict_types' => true,
        // A blank line before each block and each exit, so instructions do not run together.
        'blank_line_before_statement' => ['statements' => [
            'break', 'continue', 'do', 'for', 'foreach', 'if', 'return', 'switch', 'throw', 'try', 'while', 'yield',
        ]],
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'global_namespace_import' => [
            'import_classes' => true,
            'import_functions' => false,
            'import_constants' => false,
        ],
        'single_quote' => true,
        'strict_comparison' => true,
        'strict_param' => true,
        'void_return' => true,
    ])
    ->setFinder(array_map(
        static fn(string $path): SplFileInfo => new SplFileInfo($path),
        new ProjectCode($folder)->paths(),
    ));
