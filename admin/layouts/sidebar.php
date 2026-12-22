<?php
$current_page = basename($_SERVER['PHP_SELF']);
$active_page = $current_page === 'view_ticket.php' ? 'tickets.php' : $current_page;
$open_count = 0;
if (admin_can('tickets.read')) {
    try {
        $open_count = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'Abierto'")->fetchColumn();
    } catch (PDOException $exception) {
        error_log('Unable to count open requests: ' . $exception->getMessage());
    }
}

$operations = array_filter([
    'dashboard.php' => ['Vista general', 'fa-chart-line', 'dashboard'],
    'tickets.php' => ['Solicitudes', 'fa-inbox', 'tickets.read'],
    'clients.php' => ['Clientes', 'fa-address-book', 'clients'],
    'reports.php' => ['Reportes', 'fa-chart-simple', 'reports'],
], static fn(array $entry): bool => admin_can($entry[2]));
$administration = [];
if (($_SESSION['admin_role'] ?? '') === 'superadmin') {
    $administration = [
        'users.php' => ['Usuarios', 'fa-users'],
        'roles.php' => ['Roles y permisos', 'fa-user-shield'],
    ];
}
$portal = [
    '../index.php#viewCreate' => ['Radicar PQR', 'fa-file-circle-plus'],
    '../index.php?modo=consultar#viewSearch' => ['Consultar PQR', 'fa-magnifying-glass'],
];
$settings_active = in_array($active_page, ['settings.php', 'resend_settings.php'], true);
?>
<a class="admin-skip" href="#admin-content">Ir al contenido</a>
<aside class="sidebar">
    <div class="sidebar-header">
        <a class="sidebar-logo" href="<?= admin_home() ?>">
            <span class="sidebar-logo-plate">
                <img src="../public/images/compulago-logo.svg" width="589" height="127" alt="Compulago">
            </span>
            <small>Gestión de PQR</small>
        </a>
        <button type="button" class="admin-menu-toggle btn btn-outline" aria-expanded="true" aria-controls="admin-nav-panel" hidden>
            <i class="fa-solid fa-bars" aria-hidden="true"></i> Menú
        </button>
    </div>
    <div class="admin-nav-panel" id="admin-nav-panel">
        <nav class="sidebar-menu" aria-label="Módulos del panel">
            <?php foreach (['Operaciones' => $operations, 'Portal de clientes' => $portal, 'Administración' => $administration] as $group => $entries): ?>
                <?php if (!$entries) continue; ?>
                <p class="menu-category-label"><?= $group ?></p>
                <?php foreach ($entries as $href => [$label, $icon]): ?>
                    <a href="<?= $href === 'tickets.php' ? 'tickets.php?queue=pending' : $href ?>" class="menu-item<?= $active_page === $href ? ' active' : '' ?>"<?= $active_page === $href ? ' aria-current="page"' : '' ?><?= $group === 'Portal de clientes' ? ' target="_blank" rel="noopener noreferrer" aria-label="' . $label . ' (abre en otra pestaña)"' : '' ?>>
                        <span class="menu-item-left"><i class="fa-solid <?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
                        <?php if ($href === 'tickets.php' && $open_count > 0): ?>
                            <span class="nav-count" aria-label="<?= $open_count ?> abiertas"><?= $open_count ?></span>
                        <?php elseif ($group === 'Portal de clientes'): ?>
                            <i class="fa-solid fa-arrow-up-right-from-square menu-external-icon" aria-hidden="true"></i>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <a href="settings.php" class="sidebar-settings menu-item<?= $settings_active ? ' active' : '' ?>"<?= $settings_active ? ' aria-current="page"' : '' ?>>
                <span class="menu-item-left"><i class="fa-solid fa-sliders" aria-hidden="true"></i>Configuración</span>
            </a>
            <form method="post" action="logout.php">
                <?= csrf_input() ?>
                <button type="submit" class="menu-item sidebar-logout">
                    <span class="menu-item-left"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>Cerrar sesión</span>
                </button>
            </form>
        </div>
    </div>
</aside>
