<?php

$databasePassword = getenv('DB_PASSWORD');

if ($databasePassword === false || $databasePassword === '') {
    fwrite(
        STDERR,
        "MySQL concurrency tests require DB_PASSWORD from the process environment; .env fallback is disabled.\n",
    );
    exit(2);
}

require_once dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
