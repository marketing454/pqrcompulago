<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_queue.php';
require_admin(permission: 'reports');

$page_title = 'Reportes';
$types = $pdo->query('SELECT type, COUNT(*) AS total FROM tickets GROUP BY type ORDER BY total DESC, type')->fetchAll();
$total = array_sum(array_column($types, 'total'));
$closed = $pdo->query("SELECT COUNT(*) AS total, AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at)) AS hours FROM tickets WHERE status IN ('Resuelto', 'Cerrado')")->fetch();
$late = (int)$pdo->query('SELECT COUNT(*) FROM tickets WHERE ' . PQR_OVERDUE_SQL)->fetchColumn();
$max_count = max([1, ...array_map('intval', array_column($types, 'total'))]);
$metrics = [
    'Solicitudes registradas' => $total,
    'Resueltas o cerradas' => $total > 0 ? round(100 * $closed['total'] / $total) . '%' : '—',
    'Días hasta la última actualización de casos resueltos o cerrados' => $closed['hours'] === null ? '—' : number_format((float)$closed['hours'] / 24, 1, ',', ''),
    'Pendientes de más de 48 h' => $late,
];

include 'layouts/head.php';
include 'layouts/sidebar.php';
?>
<main class="main-content">
    <?php include 'layouts/topnav.php'; ?>

    <div class="admin-intro">
        <p>Histórico de solicitudes y seguimiento del plazo operativo de 48 horas.</p>
        <button type="button" class="btn btn-outline admin-print" onclick="window.print()">
            <i class="fa-solid fa-print" aria-hidden="true"></i> Imprimir informe
        </button>
    </div>

    <dl class="stats-grid" aria-label="Indicadores históricos">
        <?php foreach ($metrics as $label => $value): ?>
            <div class="bento-stat-card stat-left"><dt><?= $label ?></dt><dd><?= $value ?></dd></div>
        <?php endforeach; ?>
    </dl>

    <section class="card" aria-labelledby="report-types">
        <header class="card-header-flex"><h2 class="card-header-title" id="report-types">Solicitudes por tipo</h2></header>
        <?php if ($types): ?>
            <ul class="bar-list">
                <?php foreach ($types as $item): ?>
                    <?php $type = htmlspecialchars($item['type'], ENT_QUOTES, 'UTF-8'); ?>
                    <li class="bar-item">
                        <span><?= $type ?></span>
                        <meter max="<?= $max_count ?>" value="<?= (int)$item['total'] ?>" aria-label="<?= $type ?>"></meter>
                        <strong><?= (int)$item['total'] ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="admin-empty">Aún no hay solicitudes para generar un informe.</p>
        <?php endif; ?>
    </section>
<?php include 'layouts/footer.php'; ?>
