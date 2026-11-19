<?php

// One-off reset. Never called by Quasar, migrations, or normal application startup.
if (($argv[1] ?? '') !== '--execute') {
    fwrite(STDERR, "Use --execute only when explicitly authorized to reset operational records.\n");
    exit(1);
}
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$result = (new App\Services\OperationalReset())->run(__DIR__.'/../backups');
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
