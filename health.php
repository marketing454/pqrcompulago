<?php

require_once __DIR__ . '/includes/config.php';

header('Cache-Control: no-store');

try {
    $pdo->query('SELECT 1 FROM tickets LIMIT 0');
    $pdo->query('SELECT email_status FROM ticket_replies LIMIT 0');
    $pdo->query('SELECT u.deleted_at, r.permissions FROM users_admin u JOIN admin_roles r ON r.code = u.role LIMIT 0');
    $pdo->query('SELECT token_hash FROM admin_account_links LIMIT 0');
    $pdo->query('SELECT requested_at FROM admin_recovery_queue LIMIT 0');
    http_response_code(204);
} catch (PDOException $e) {
    error_log('PQR readiness check failed: ' . $e->getMessage());
    http_response_code(503);
}
