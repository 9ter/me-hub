<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Bangkok');

require __DIR__ . '/helpers.php';
require __DIR__ . '/Input.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/meta.php';
require __DIR__ . '/machines.php';
require __DIR__ . '/technicians.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/admins.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/employees.php';
require __DIR__ . '/signatures.php';

$GLOBALS['mehub_config'] = require (getenv('MEHUB_CONFIG') ?: __DIR__ . '/../config.php');

function cfg(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['mehub_config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $socket = cfg('db.socket');
        $dsn = $socket
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, cfg('db.name'))
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', cfg('db.host'), cfg('db.port'), cfg('db.name'));
        $pdo = new PDO($dsn, cfg('db.user'), cfg('db.pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}
