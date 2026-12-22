<?php

const ADMIN_PERMISSIONS = [
    'dashboard' => 'Ver vista general',
    'tickets.read' => 'Consultar solicitudes y adjuntos',
    'tickets.write' => 'Responder solicitudes y cambiar su estado',
    'clients' => 'Consultar directorio de clientes',
    'reports' => 'Consultar reportes',
    'settings' => 'Consultar configuración',
];

function admin_permissions(string $role, string $stored): array
{
    if ($role === 'superadmin') {
        return array_keys(ADMIN_PERMISSIONS);
    }
    $permissions = json_decode($stored, true);
    return is_array($permissions) ? array_values(array_intersect(array_keys(ADMIN_PERMISSIONS), $permissions)) : [];
}

function admin_can(string $permission): bool
{
    return in_array($permission, $_SESSION['admin_permissions'] ?? [], true);
}

function admin_home(): string
{
    foreach (['dashboard' => 'dashboard.php', 'tickets.read' => 'tickets.php', 'clients' => 'clients.php',
        'reports' => 'reports.php', 'settings' => 'settings.php'] as $permission => $route) {
        if (admin_can($permission)) {
            return $route;
        }
    }
    return 'change_password.php';
}

function admin_require_permission(string $permission): void
{
    if (!admin_can($permission)) {
        http_response_code(403);
        exit('No tienes permiso para acceder a este módulo.');
    }
}

function admin_access_transaction(PDO $pdo, int $actor_id, callable $action): void
{
    $pdo->beginTransaction();
    try {
        // Serialize access administration, including concurrent changes to superadministrators.
        $lock = $pdo->query("SELECT code FROM admin_roles WHERE code = 'superadmin' FOR UPDATE");
        $lock->fetchColumn();
        $check = $pdo->prepare("SELECT password FROM users_admin WHERE id = ? AND role = 'superadmin' AND deleted_at IS NULL FOR UPDATE");
        $check->execute([$actor_id]);
        $credential = $check->fetchColumn();
        if (!$credential || !hash_equals(hash('sha256', $credential), $_SESSION['admin_credential'] ?? '')) {
            throw new DomainException('Tu cuenta ya no puede administrar accesos.');
        }
        $action();
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function admin_access_error(Throwable $exception, string $duplicate, string $fallback): string
{
    if ($exception instanceof DomainException) {
        return $exception->getMessage();
    }
    if ($exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1062) {
        return $duplicate;
    }
    error_log('Admin access operation failed: ' . get_class($exception));
    return $fallback;
}
