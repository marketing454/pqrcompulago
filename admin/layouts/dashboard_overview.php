<?php
if (empty($dashboard_toolbar)) {
    http_response_code(404);
    exit;
}

$open_percent = $total_tickets ? 100 * $summary['open'] / $total_tickets : 0;
$processing_end = $open_percent + ($total_tickets ? 100 * $summary['processing'] / $total_tickets : 0);
$age_buckets = [
    ['Menos de 24 h', $summary['under_24'], 'green'],
    ['24 a 48 h', $summary['from_24_to_48'], 'amber'],
    ['Más de 48 h', $summary['overdue'], 'red'],
];
?>
<section class="dashboard-section" aria-labelledby="dashboard-summary-title">
    <header class="dashboard-summary-header">
        <div class="dashboard-summary-title">
            <h2 id="dashboard-summary-title">Resumen de solicitudes</h2>
            <p><?= $escape($date_range) ?></p>
            <p class="dashboard-comparison" title="<?= $escape($format_long($previous_start) . ' al ' . $format_long($period_start->modify('-1 day'))) ?>">
                <i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> vs. <?= $period_key === 'week' ? 'semana anterior' : 'período anterior' ?>
            </p>
        </div>
        <div class="dashboard-controls">
            <form class="dashboard-period" action="dashboard.php" method="get" data-admin-get>
                <?php if ($queue_sort === 'newest'): ?><input type="hidden" name="queue_order" value="newest"><?php endif; ?>
                <div class="dashboard-select"><i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
                    <select id="dashboard-period" name="period" aria-label="Período de análisis">
                        <?php foreach ($periods as $key => $option): ?>
                            <option value="<?= $key ?>"<?= $period_key === $key ? ' selected' : '' ?>><?= $option['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="dashboard-button dashboard-primary" type="submit">Aplicar</button>
            </form>
            <details class="dashboard-export">
                <summary class="dashboard-button"><i class="fa-solid fa-download" aria-hidden="true"></i> Exportar <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
                <div class="dashboard-dropdown">
                    <a href="dashboard.php?<?= $escape($dashboard_query) ?>&amp;export=csv" download>Descargar CSV</a>
                    <button type="button" onclick="window.print()">Imprimir resumen</button>
                </div>
            </details>
            <a class="dashboard-button dashboard-refresh" href="dashboard.php?<?= $escape($dashboard_query) ?>" aria-label="Actualizar resumen" title="Actualizar resumen"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></a>
        </div>
    </header>

    <dl class="dashboard-metrics">
        <?php foreach ($metrics as $key => [$label, $icon]): ?>
            <div class="dashboard-metric metric-<?= $key ?>">
                <div>
                    <dt><?= $label ?></dt>
                    <dd><strong><?= $summary[$key] ?></strong>
                        <span class="dashboard-delta<?= $summary[$key] !== $previous[$key] ? ' has-change' : '' ?>"><?= dashboard_delta($summary[$key], $previous[$key]) ?></span></dd>
                </div>
                <span class="dashboard-metric-icon" aria-hidden="true"><i class="<?= $icon ?>"></i></span>
            </div>
        <?php endforeach; ?>
    </dl>
    <div class="dashboard-grid dashboard-summary-grid">
        <div class="dashboard-panel">
            <dl class="dashboard-service" aria-label="Indicadores de atención">
                <div><dt>Tiempo medio de primera respuesta</dt><dd><?= $first_response ?></dd></div>
                <div><dt>Tasa de resolución</dt><dd><?= $rate ?></dd></div>
                <div title="Entre las solicitudes que recibieron una respuesta"><dt>Respuesta en ≤ 48 h (SLA)</dt><dd><?= $sla_rate ?></dd></div>
            </dl>
        </div>
        <section class="dashboard-panel" aria-labelledby="dashboard-age">
            <h3 id="dashboard-age">Antigüedad de pendientes</h3>
            <ul class="dashboard-ages">
                <?php foreach ($age_buckets as [$label, $value, $color]): ?>
                    <li><span class="dashboard-dot tone-<?= $color ?>" aria-hidden="true"></span> <?= $label ?> <strong><?= $value ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</section>

<section class="dashboard-section" aria-labelledby="dashboard-analysis">
    <h2 class="dashboard-section-heading" id="dashboard-analysis">Análisis de solicitudes</h2>
    <div class="dashboard-grid">
        <section class="dashboard-panel dashboard-volume" aria-labelledby="dashboard-volume">
            <h3 id="dashboard-volume">Volumen de solicitudes</h3>
            <?php if ($total_tickets > 0): ?>
                <div class="dashboard-plot">
                    <div class="dashboard-plot-axis" aria-hidden="true"><span><?= $volume_max ?></span><span>0</span></div>
                    <div class="volume-scroll" tabindex="0" role="region" aria-label="Volumen por fecha">
                        <ol class="volume-chart">
                            <?php foreach ($volume_data as $index => $value): ?>
                                <li>
                                    <span class="volume-track">
                                        <span class="dashboard-volume-bar<?= $value === 0 ? ' zero' : '' ?>" style="--volume: <?= 100 * $value / $volume_max ?>%">
                                            <?php if ($value): ?><strong><?= $value ?></strong><?php endif; ?>
                                        </span>
                                    </span>
                                    <?php if (!$value): ?><span class="dashboard-sr-only">0 solicitudes</span><?php endif; ?>
                                    <span class="volume-label<?= $value ? ' has-volume' : '' ?>"><?= $escape($volume_labels[$index]) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                </div>
            <?php else: ?>
                <p class="dashboard-empty">No se recibieron solicitudes en este período.</p>
            <?php endif; ?>
        </section>

        <section class="dashboard-panel" aria-labelledby="dashboard-status">
            <h3 id="dashboard-status">Estado de las solicitudes</h3>
            <div class="dashboard-status-layout">
                <div class="dashboard-ring<?= $total_tickets ? '' : ' is-empty' ?>" style="--open: <?= $open_percent ?>%; --processing: <?= $processing_end ?>%">
                    <div><strong><?= $total_tickets ? round($open_percent) . ' %' : '—' ?></strong><span>Abiertas</span></div>
                </div>
                <ul class="dashboard-legend">
                    <?php foreach ($status_totals as $label => $number): ?>
                        <li><span class="dashboard-dot tone-<?= ['Abiertas' => 'green', 'En proceso' => 'amber'][$label] ?? 'blue' ?>" aria-hidden="true"></span>
                            <span><?= $label ?></span><strong><?= $number ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>

        <section class="dashboard-panel" aria-labelledby="dashboard-types">
            <h3 id="dashboard-types">Solicitudes por tipo</h3>
            <ul class="dashboard-bars">
                <?php foreach ($types as $label => $value): ?>
                    <li><span><?= $escape($label) ?></span><meter max="<?= max(1, ...array_values($types)) ?>" value="<?= $value ?>" aria-label="<?= $escape($label) ?>"></meter><strong><?= $value ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="dashboard-panel" aria-labelledby="dashboard-channels">
            <h3 id="dashboard-channels">Canales de origen</h3>
            <ul class="dashboard-bars">
                <li><span>Sin registro</span><meter max="<?= max(1, $total_tickets) ?>" value="<?= $total_tickets ?>" aria-label="Solicitudes sin canal registrado"></meter><strong><?= $total_tickets ?></strong></li>
            </ul>
            <p class="module-note">El canal de origen no se registra en las solicitudes actuales.</p>
        </section>
    </div>
</section>

<?php if ($can_read_tickets): ?>
    <section class="dashboard-section" aria-labelledby="dashboard-team">
        <h2 id="dashboard-team" class="dashboard-section-heading">Gestión del equipo</h2>
        <div class="dashboard-grid">
            <section class="dashboard-panel" aria-labelledby="dashboard-performance">
                <h3 id="dashboard-performance">Rendimiento del equipo</h3>
                <p class="module-note">Según las respuestas enviadas en el período.</p>
                <?php if ($team): ?>
                    <div class="dashboard-team-table" tabindex="0" role="region" aria-labelledby="dashboard-performance">
                        <table>
                            <thead><tr><th scope="col">Asesor</th><th scope="col">Atendidas</th><th scope="col">Resueltas o cerradas</th><th scope="col">Pendientes</th><th scope="col">Resolución</th></tr></thead>
                            <tbody>
                                <?php foreach ($team as $member): ?>
                                    <tr>
                                        <th scope="row"><span class="dashboard-member"><span class="dashboard-member-avatar" aria-hidden="true"><?= $escape($initials_of($member['name'])) ?></span><?= $escape($member['name']) ?></span></th>
                                        <td><?= (int)$member['attended'] ?></td><td><?= (int)$member['resolved'] ?></td><td><?= (int)$member['pending'] ?></td>
                                        <td><?= $member['attended'] ? round(100 * $member['resolved'] / $member['attended']) . ' %' : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?><p class="dashboard-empty">No hay asesores activos.</p><?php endif; ?>
            </section>
            <section class="dashboard-panel" aria-labelledby="dashboard-activity">
                <h3 id="dashboard-activity">Actividad reciente</h3>
                <?php if ($activity): ?>
                    <ul class="dashboard-activity">
                        <?php foreach ($activity as $event): ?>
                            <?php $happened = strtotime($event['happened_at']); ?>
                            <li><a href="view_ticket.php?id=<?= (int)$event['ticket_id'] ?>" data-ticket-preview aria-haspopup="dialog">
                                <i class="fa-regular <?= $event['kind'] === 'reply' ? 'fa-envelope' : 'fa-file-lines' ?>" aria-hidden="true"></i>
                                <span><?= $escape($event['actor']) ?> <?= $event['kind'] === 'reply' ? 'respondió' : 'registró la solicitud' ?> <strong><?= $escape($event['radicado']) ?></strong></span>
                                <time datetime="<?= date('c', $happened) ?>"><?= date('j/m, H:i', $happened) ?></time>
                            </a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?><p class="dashboard-empty">No hay actividad en el período seleccionado.</p><?php endif; ?>
            </section>
        </div>
    </section>
<?php endif; ?>
