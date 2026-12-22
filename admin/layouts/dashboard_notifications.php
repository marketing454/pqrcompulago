<?php $pending_count = (int)$queue_counts['pending']; ?>
<details class="dashboard-notifications"<?= ($_GET['notifications'] ?? '') === 'open' ? ' open' : '' ?>>
    <summary class="dashboard-bell" aria-label="Notificaciones, <?= $pending_count ?> <?= $pending_count === 1 ? 'solicitud pendiente' : 'solicitudes pendientes' ?>" title="Notificaciones">
        <i class="fa-regular fa-bell" aria-hidden="true"></i>
        <?php if ($pending_count): ?>
            <span class="dashboard-bell-count" aria-hidden="true"><?= $pending_count > 99 ? '99+' : $pending_count ?></span>
        <?php endif; ?>
    </summary>
    <section class="dashboard-notification-panel" aria-labelledby="dashboard-notification-title">
        <header class="dashboard-notification-header">
            <div>
                <h2 id="dashboard-notification-title">Pendientes de atención</h2>
                <p><?= $pending_count ?> <?= $pending_count === 1 ? 'solicitud pendiente' : 'solicitudes pendientes' ?></p>
            </div>
            <?php if ($queue_items): ?>
                <form method="get" action="dashboard.php" data-admin-get>
                    <input type="hidden" name="period" value="<?= $escape($period_key) ?>">
                    <input type="hidden" name="notifications" value="open">
                    <select name="queue_order" aria-label="Orden de pendientes" onchange="this.form.requestSubmit()" data-notification-sort>
                        <option value="oldest"<?= $queue_sort === 'oldest' ? ' selected' : '' ?>>Más antiguas primero</option>
                        <option value="newest"<?= $queue_sort === 'newest' ? ' selected' : '' ?>>Más recientes primero</option>
                    </select>
                    <noscript><button class="dashboard-button" type="submit">Aplicar</button></noscript>
                </form>
            <?php endif; ?>
        </header>
        <?php if ($queue_items): ?>
            <ul class="dashboard-notification-list">
                <?php foreach ($queue_items as $item): ?>
                    <?php $created = new DateTimeImmutable($item['created_at']); ?>
                    <li>
                        <a href="view_ticket.php?id=<?= (int)$item['id'] ?>" data-ticket-preview aria-haspopup="dialog">
                            <span class="dashboard-member-avatar" aria-hidden="true"><?= $escape($initials_of($item['client_name'])) ?></span>
                            <span class="dashboard-notification-copy">
                                <strong><?= $escape($item['radicado']) ?></strong>
                                <span><?= $escape($item['type']) ?> · <?= $escape($item['client_name']) ?></span>
                                <time datetime="<?= $created->format(DATE_ATOM) ?>"><?= $created->format('j') ?> <?= mb_strtolower($month_names[(int)$created->format('n')]) ?> <?= $created->format('Y, H:i') ?></time>
                            </span>
                            <span class="dashboard-notification-meta">
                                <span class="dashboard-notification-status"><?= $escape($item['status']) ?></span>
                                <span class="dashboard-queue-age<?= $item['overdue'] ? ' is-overdue' : '' ?>"><i class="fa-regular fa-clock" aria-hidden="true"></i> <?= dashboard_duration((int)$item['age_minutes']) ?></span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="dashboard-notification-empty"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> No hay solicitudes pendientes.</p>
        <?php endif; ?>
        <footer class="dashboard-notification-footer">
            <a href="tickets.php?queue=overdue&amp;sort=<?= $queue_sort ?>" class="dashboard-button"><i class="fa-regular fa-clock" aria-hidden="true"></i> Más de 48 h (<?= (int)$queue_counts['overdue'] ?>)</a>
            <a href="tickets.php?queue=pending&amp;sort=<?= $queue_sort ?>" class="dashboard-button dashboard-primary">Ver pendientes <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </footer>
    </section>
</details>
