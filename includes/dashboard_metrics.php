<?php

function dashboard_summary(PDO $pdo, array $range): array
{
    $statement = $pdo->prepare("SELECT COUNT(*) AS total,
        SUM(status = 'Abierto') AS open,
        SUM(status = 'En Proceso') AS processing,
        SUM(status IN ('Resuelto', 'Cerrado')) AS resolved,
        SUM(" . PQR_OVERDUE_SQL . ") AS overdue,
        SUM(" . PQR_PENDING_SQL . " AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS under_24,
        SUM(" . PQR_PENDING_SQL . " AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 48 HOUR) AND DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS from_24_to_48
        FROM tickets WHERE created_at >= ? AND created_at < ?");
    $statement->execute($range);
    return array_map('intval', $statement->fetch());
}

function dashboard_response_metrics(PDO $pdo, array $range): array
{
    $statement = $pdo->prepare("SELECT AVG(wait_seconds) AS average_wait,
        ROUND(100 * AVG(wait_seconds <= 172800)) AS sla
        FROM (
            SELECT TIMESTAMPDIFF(SECOND, t.created_at, MIN(r.created_at)) AS wait_seconds
            FROM tickets t JOIN ticket_replies r ON r.ticket_id = t.id
            WHERE t.created_at >= ? AND t.created_at < ?
              AND r.user_id IS NOT NULL AND COALESCE(r.is_internal, 0) = 0 AND r.created_at >= t.created_at
            GROUP BY t.id, t.created_at
        ) AS first_replies");
    $statement->execute($range);
    return $statement->fetch();
}

function dashboard_duration(int $minutes): string
{
    $minutes = max(0, $minutes);
    if ($minutes >= 1440) {
        return intdiv($minutes, 1440) . ' d ' . intdiv($minutes % 1440, 60) . ' h';
    }
    return $minutes >= 60 ? intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min' : $minutes . ' min';
}

function dashboard_delta(int $current, int $previous): string
{
    if ($current === $previous) {
        return 'Sin cambio';
    }
    if ($previous === 0) {
        return '+' . $current;
    }
    return ($current > $previous ? '↑ ' : '↓ ') . round(abs($current - $previous) * 100 / $previous) . ' %';
}

function dashboard_team(PDO $pdo, array $range): array
{
    $statement = $pdo->prepare("SELECT u.name, COUNT(r.id) AS replies,
        COUNT(DISTINCT t.id) AS attended,
        COUNT(DISTINCT CASE WHEN t.status IN ('Abierto', 'En Proceso') THEN t.id END) AS pending,
        COUNT(DISTINCT CASE WHEN t.status IN ('Resuelto', 'Cerrado') THEN t.id END) AS resolved
        FROM users_admin u
        LEFT JOIN ticket_replies r ON r.user_id = u.id AND COALESCE(r.is_internal, 0) = 0
            AND r.created_at >= ? AND r.created_at < ?
        LEFT JOIN tickets t ON t.id = r.ticket_id
        WHERE u.deleted_at IS NULL
        GROUP BY u.id, u.name ORDER BY replies DESC, u.name LIMIT 12");
    $statement->execute($range);
    return $statement->fetchAll();
}

function dashboard_activity(PDO $pdo, array $range): array
{
    $statement = $pdo->prepare("SELECT * FROM (
        SELECT t.id AS ticket_id, t.created_at AS happened_at, t.client_name AS actor, t.radicado, 'created' AS kind
        FROM tickets t WHERE t.created_at >= ? AND t.created_at < ?
        UNION ALL
        SELECT t.id, r.created_at, COALESCE(u.name, t.client_name), t.radicado, 'reply'
        FROM ticket_replies r JOIN tickets t ON t.id = r.ticket_id
        LEFT JOIN users_admin u ON u.id = r.user_id
        WHERE COALESCE(r.is_internal, 0) = 0 AND r.created_at >= ? AND r.created_at < ?
    ) AS activity ORDER BY happened_at DESC, ticket_id DESC LIMIT 6");
    $statement->execute([...$range, ...$range]);
    return $statement->fetchAll();
}
