<?php
final class Database {
    public static function connect(array $c): PDO {
        $dsn = "mysql:host={$c['host']};dbname={$c['name']};charset=".($c['charset'] ?? 'utf8mb4');
        return new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
