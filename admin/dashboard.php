<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_queue.php';
require_once __DIR__ . '/../includes/dashboard_metrics.php';
require_admin(permission: 'dashboard');

$page_title = "Vista general";

// Período seleccionado para las métricas y los gráficos.
$periods = [
    'today' => ['label' => 'Hoy'],
    'yesterday' => ['label' => 'Ayer'],
    'week' => ['label' => 'Última semana'],
    'month' => ['label' => 'Último mes'],
    'quarter' => ['label' => 'Últimos 3 meses'],
    'half_year' => ['label' => 'Últimos 6 meses'],
    'year' => ['label' => 'Último año'],
    'five_years' => ['label' => 'Últimos 5 años'],
];

$requested_period = $_GET['period'] ?? 'week';
$period_key = is_string($requested_period) && isset($periods[$requested_period]) ? $requested_period : 'week';

$today = new DateTimeImmutable('today');
$months_before = static function (int $months) use ($today): DateTimeImmutable {
    $target_month = $today->modify('first day of this month')->modify("-$months months");
    $day = min((int)$today->format('d'), (int)$target_month->format('t'));

    return $target_month->setDate(
        (int)$target_month->format('Y'),
        (int)$target_month->format('n'),
        $day
    );
};

$period_start = match ($period_key) {
    'today' => $today,
    'yesterday' => $today->modify('-1 day'),
    'week' => $today->modify('-6 days'),
    'month' => $months_before(1),
    'quarter' => $months_before(3),
    'half_year' => $months_before(6),
    'year' => $months_before(12),
    'five_years' => $months_before(60),
};
$period_end = $period_key === 'yesterday' ? $today : $today->modify('+1 day');

$ticket_scope = 'created_at >= ? AND created_at < ?';
$scope_params = [
    $period_start->format('Y-m-d H:i:s'),
    $period_end->format('Y-m-d H:i:s')
];

$summary = dashboard_summary($pdo, $scope_params);
$days_in_period = (int)$period_start->diff($period_end)->days;
$previous_start = $period_start->modify("-$days_in_period days");
$previous = dashboard_summary($pdo, [$previous_start->format('Y-m-d H:i:s'), $scope_params[0]]);
$response_metrics = dashboard_response_metrics($pdo, $scope_params);
$total_tickets = $summary['total'];
$rate = $total_tickets > 0 ? round(100 * $summary['resolved'] / $total_tickets) . ' %' : '—';
$first_response = $response_metrics['average_wait'] === null
    ? '—' : dashboard_duration((int) round((float)$response_metrics['average_wait'] / 60));
$sla_rate = $response_metrics['sla'] === null ? '—' : (int)$response_metrics['sla'] . ' %';

if (($_GET['export'] ?? '') === 'csv') {
    send_security_headers(true);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="resumen-pqr.csv"');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Indicador', 'Período seleccionado', 'Período anterior'], ';', '"', '');
    fputcsv($output, ['Fechas', $period_start->format('Y-m-d') . ' / ' . $period_end->modify('-1 day')->format('Y-m-d'),
        $previous_start->format('Y-m-d') . ' / ' . $period_start->modify('-1 day')->format('Y-m-d')], ';', '"', '');
    foreach (['total' => 'Solicitudes recibidas', 'open' => 'Abiertas', 'resolved' => 'Resueltas o cerradas', 'overdue' => 'Pendientes de más de 48 h'] as $key => $label) {
        fputcsv($output, [$label, $summary[$key], $previous[$key]], ';', '"', '');
    }
    foreach (['Primera respuesta' => $first_response, 'Tasa de resolución' => $rate, 'SLA de primera respuesta' => $sla_rate] as $label => $value) {
        fputcsv($output, [$label, $value, ''], ';', '"', '');
    }
    fclose($output);
    exit;
}

// Agrupar el volumen según el período para mantener el gráfico legible.
$volume_granularity = 'month';
$volume_group = "DATE_FORMAT(created_at, '%Y-%m-01')";
if (in_array($period_key, ['today', 'yesterday', 'week', 'month'], true)) {
    $volume_granularity = 'day';
    $volume_group = 'DATE(created_at)';
} elseif (in_array($period_key, ['quarter', 'half_year'], true)) {
    $volume_granularity = 'week';
    $volume_group = 'DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY)';
}

$volume_stmt = $pdo->prepare("SELECT $volume_group AS bucket, COUNT(*) AS total FROM tickets WHERE $ticket_scope GROUP BY bucket ORDER BY bucket");
$volume_stmt->execute($scope_params);
$volume_counts = [];
foreach ($volume_stmt->fetchAll() as $volume_row) {
    $volume_counts[(string)$volume_row['bucket']] = (int)$volume_row['total'];
}

$month_names = [1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic'];
$volume_labels = [];
$volume_data = [];

if ($volume_granularity === 'day') {
    for ($cursor = $period_start; $cursor < $period_end; $cursor = $cursor->modify('+1 day')) {
        $bucket = $cursor->format('Y-m-d');
        $volume_labels[] = $cursor->format('d') . ' ' . $month_names[(int)$cursor->format('n')];
        $volume_data[] = $volume_counts[$bucket] ?? 0;
    }
} elseif ($volume_granularity === 'week') {
    $cursor = $period_start->modify('monday this week');
    while ($cursor < $period_end) {
        $bucket = $cursor->format('Y-m-d');
        $volume_labels[] = 'Sem. ' . $cursor->format('d') . ' ' . $month_names[(int)$cursor->format('n')];
        $volume_data[] = $volume_counts[$bucket] ?? 0;
        $cursor = $cursor->modify('+7 days');
    }
} else {
    $cursor = $period_start->modify('first day of this month');
    while ($cursor < $period_end) {
        $bucket = $cursor->format('Y-m-01');
        $volume_labels[] = $month_names[(int)$cursor->format('n')] . ' ' . $cursor->format('Y');
        $volume_data[] = $volume_counts[$bucket] ?? 0;
        $cursor = $cursor->modify('+1 month');
    }
}

$can_read_tickets = admin_can('tickets.read');
$queue_sort = ($_GET['queue_order'] ?? '') === 'newest' ? 'newest' : 'oldest';
if ($can_read_tickets) {
    $queue_counts = $pdo->query('SELECT COUNT(*) AS pending, SUM(' . PQR_OVERDUE_SQL . ') AS overdue FROM tickets WHERE ' . PQR_PENDING_SQL)->fetch();
    $queue_direction = $queue_sort === 'newest' ? 'DESC' : 'ASC';
    $queue_items = $pdo->query('SELECT id, radicado, type, client_name, status, created_at,
        TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS age_minutes, (' . PQR_OVERDUE_SQL . ') AS overdue
        FROM tickets WHERE ' . PQR_PENDING_SQL . " ORDER BY created_at $queue_direction, id $queue_direction LIMIT 4")->fetchAll();
    $team = dashboard_team($pdo, $scope_params);
    $activity = dashboard_activity($pdo, $scope_params);
}

$type_stmt = $pdo->prepare("SELECT type, COUNT(*) AS total FROM tickets WHERE $ticket_scope GROUP BY type ORDER BY total DESC, type");
$type_stmt->execute($scope_params);
$types = ['Cotización' => 0, 'Petición' => 0, 'Queja' => 0, 'Reclamo' => 0];
foreach ($type_stmt->fetchAll() as $row) {
    $type = ['Consultas' => 'Consulta', 'Quejas' => 'Queja', 'Reclamos' => 'Reclamo'][$row['type']] ?? $row['type'];
    $types[$type] = ($types[$type] ?? 0) + (int)$row['total'];
}
arsort($types);

$metrics = [
    'total' => ['Solicitudes recibidas', 'fa-regular fa-copy'],
    'open' => ['Abiertas', 'fa-regular fa-folder-open'],
    'resolved' => ['Resueltas o cerradas', 'fa-regular fa-circle-check'],
    'overdue' => ['Pendientes de más de 48 h', 'fa-regular fa-clock'],
];
$status_totals = [
    'Abiertas' => $summary['open'], 'En proceso' => $summary['processing'], 'Resueltas o cerradas' => $summary['resolved'],
];
$volume_max = max(1, ...$volume_data);
$day_end = $period_end->modify('-1 day');
$month_long = [1 => 'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$format_long = static fn(DateTimeImmutable $date): string => $date->format('j') . ' de ' . $month_long[(int)$date->format('n')] . ' de ' . $date->format('Y');
$same_month = $day_end->format('Y-m') === $period_start->format('Y-m');
$date_range = $period_start == $day_end ? $format_long($day_end)
    : ($same_month ? $period_start->format('j') . ' al ' : $format_long($period_start) . ' al ') . $format_long($day_end);
$dashboard_query = http_build_query(['period' => $period_key, 'queue_order' => $queue_sort]);
$dashboard_toolbar = true;
$escape = static fn(?string $value): string => htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$initials_of = static function (string $name): string {
    $initials = '';
    foreach (array_slice(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY), 0, 2) as $word) {
        $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
    return $initials;
};

include 'layouts/head.php';
include 'layouts/sidebar.php';
?>
<main class="main-content dashboard-page">
    <?php include 'layouts/topnav.php'; ?>

    <?php include __DIR__ . '/layouts/dashboard_overview.php'; ?>
    <?php if ($can_read_tickets) include __DIR__ . '/layouts/ticket_drawer.php'; ?>
<?php include 'layouts/footer.php'; ?>
