<?php

declare(strict_types=1);

require_once __DIR__ . '/Template.php';
require_once __DIR__ . '/Diff.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Library.php';
require_once __DIR__ . '/Http.php';
require_once __DIR__ . '/App.php';
require_once __DIR__ . '/Examples.php';

/** The database path from PROMPTBOOK_DB, or data/promptbook.sqlite in the project folder. */
function promptbook_database_path(): string
{
    $path = getenv('PROMPTBOOK_DB');
    return is_string($path) && $path !== '' ? $path : dirname(__DIR__) . '/data/promptbook.sqlite';
}

function promptbook_library(): Promptbook\Library
{
    $path = promptbook_database_path();
    $new = $path === ':memory:' || !file_exists($path);
    $library = new Promptbook\Library(Promptbook\Database::open($path));
    if ($new && getenv('PROMPTBOOK_EXAMPLES') !== '0') {
        Promptbook\Examples::add($library);
    }
    return $library;
}
