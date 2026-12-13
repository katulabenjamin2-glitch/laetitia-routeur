<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
$configFile = ROOT . '/config/config.php';
if (!is_file($configFile)) {
    header('Location: install/');
    exit;
}
$config = require $configFile;
date_default_timezone_set($config['app']['timezone'] ?? 'Africa/Kinshasa');
session_name($config['app']['session_name'] ?? 'LAETITIA_MIKROTIK_SESSID');
session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>false]);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once ROOT.'/app/lib/Database.php';
require_once ROOT.'/app/lib/Security.php';
require_once ROOT.'/app/lib/RouterOSClient.php';
require_once ROOT.'/app/lib/Discovery.php';
$pdo = Database::connect($config['db']);
// Migration additive pour les bases V0.2 déjà existantes.
try {
    $ticketColumns = $pdo->query('SHOW COLUMNS FROM tickets')->fetchAll(PDO::FETCH_COLUMN);
    $ticketMigrations = [
        'router_user_id' => 'ALTER TABLE tickets ADD COLUMN router_user_id VARCHAR(32) NULL',
        'provisioned_at' => 'ALTER TABLE tickets ADD COLUMN provisioned_at DATETIME NULL',
        'disabled_at' => 'ALTER TABLE tickets ADD COLUMN disabled_at DATETIME NULL'
    ];
    foreach ($ticketMigrations as $column => $ddl) {
        if (!in_array($column, $ticketColumns, true)) {
            $pdo->exec($ddl);
            $ticketColumns[] = $column;
        }
    }
} catch (Throwable $migrationError) {
    log_event('Migration base : '.$migrationError->getMessage());
    throw $migrationError;
}
