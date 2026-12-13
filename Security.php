<?php
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function verify_csrf(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    if (!$sent || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419); throw new RuntimeException('Session expirée ou jeton de sécurité invalide. Recharge la page.');
    }
}
function require_login(): void {
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php'); exit;
    }
}
function log_event(string $message): void {
    $line = '['.date('Y-m-d H:i:s').'] '.$message.PHP_EOL;
    @file_put_contents(ROOT.'/storage/logs/app.log', $line, FILE_APPEND);
}
