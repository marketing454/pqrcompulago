<?php
$admin_name = $_SESSION['admin_name'] ?? 'Agente';
?>
<header class="top-nav" id="admin-content">
    <h1 class="top-title">
        <?php if (isset($topnav_heading)): ?><i class="fa-regular fa-folder-open" aria-hidden="true"></i><?php endif; ?>
        <?= htmlspecialchars($topnav_heading ?? $page_title ?? 'Panel administrativo', ENT_QUOTES, 'UTF-8') ?>
    </h1>
    <?php if (!empty($dashboard_toolbar)): ?>
        <div class="dashboard-top-actions">
            <?php if ($can_read_tickets): ?>
                <form class="dashboard-search" method="get" action="tickets.php" data-admin-get role="search">
                    <button type="submit" aria-label="Buscar solicitudes"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
                    <input type="search" name="search" aria-label="Buscar PQR, cliente o documento" placeholder="Buscar PQR, cliente o documento" required>
                </form>
                <?php include __DIR__ . '/dashboard_notifications.php'; ?>
            <?php endif; ?>
        </div>
        <details class="dashboard-profile">
            <summary class="user-chip" aria-label="Cuenta de <?= htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8') ?>">
    <?php else: ?>
        <div class="user-chip">
    <?php endif; ?>
        <span class="avatar-circle" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($admin_name, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
        <span class="user-chip-copy">
            <strong><?= htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8') ?></strong>
            <small><?= htmlspecialchars($_SESSION['admin_role_name'] ?? 'Usuario', ENT_QUOTES, 'UTF-8') ?></small>
        </span>
    <?php if (!empty($dashboard_toolbar)): ?>
                <i class="fa-solid fa-chevron-down dashboard-profile-chevron" aria-hidden="true"></i>
            </summary>
            <div class="dashboard-dropdown">
                <a href="settings.php">Mi cuenta</a>
                <form method="post" action="logout.php"><?= csrf_input() ?><button type="submit">Cerrar sesión</button></form>
            </div>
        </details>
    <?php else: ?>
        </div>
    <?php endif; ?>
</header>
<div class="content-body">
