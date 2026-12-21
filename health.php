<?php

require_once __DIR__ . '/includes/config.php';

header('Cache-Control: no-store');

try {
    $pdo->query('SELECT 1 FROM tickets LIMIT 0');
    http_response_code(204);
} catch (PDOException $e) {
    error_log('PQR readiness check failed: ' . $e->getMessage());
    http_response_code(503);
}
