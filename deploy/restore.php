<?php
// Only initializes a new volume. Existing production data is never overwritten.
$target = getenv('DB_DATABASE');
if (!$target || (is_file($target) && filesize($target) > 0)) exit(0);
$key = base64_decode(substr((string) getenv('APP_KEY'), 7), true);
$encrypted = file_get_contents(__DIR__.'/initial-data.enc');
if ($key === false || strlen($key) !== 32 || strlen($encrypted) < 29) throw new RuntimeException('Invalid initial data encryption.');
$compressed = openssl_decrypt(substr($encrypted, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($encrypted, 0, 12), substr($encrypted, 12, 16));
if ($compressed === false || ($database = gzdecode($compressed)) === false) throw new RuntimeException('Initial data could not be verified.');
if (substr($database, 0, 16) !== "SQLite format 3\0") throw new RuntimeException('Invalid database snapshot.');
if (file_put_contents($target, $database, LOCK_EX) !== strlen($database)) throw new RuntimeException('Could not initialize database.');
echo "Initial database restored.\n";
