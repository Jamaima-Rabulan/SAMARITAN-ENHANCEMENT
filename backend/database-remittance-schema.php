<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

foreach (['agent_remittances', 'manager_remittances'] as $table) {
    echo PHP_EOL . "=== {$table} COLUMNS ===" . PHP_EOL;

    foreach (DB::select("SHOW COLUMNS FROM `{$table}`") as $column) {
        echo "{$column->Field} | {$column->Type}" . PHP_EOL;
    }
}

echo PHP_EOL . "=== REMITTANCE 4002 / 4003 ===" . PHP_EOL;

dump(
    DB::table('agent_remittances')
        ->whereIn('id', [4002, 4003])
        ->get()
);

echo PHP_EOL . "READ ONLY — NO CHANGES MADE." . PHP_EOL;
