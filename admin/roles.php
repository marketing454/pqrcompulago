<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_admin('superadmin');
send_security_headers(true);

$page_title = 'Roles y permisos';
$error = '';
$notice = $_SESSION['roles_notice'] ?? '';
unset($_SESSION['roles_notice']);
$mode = match ($_GET['mode'] ?? '') {
    'new' => 'new', 'edit' => 'edit', 'delete' => 'delete', default => '',
};
$code = account_text($_GET, 'role');
$record = ['name' => '', 'description' => '', 'permissions' => '[]'];
$permissions = [];

if (in_array($mode, ['edit', 'delete'], true)) {
    $find = $pdo->prepare('SELECT name, description, permissions FROM admin_roles WHERE code = ?');
    $find->execute([$code]);
    $record = $find->fetch();
    if (!$record) {
        http_response_code(404);
        exit('No se encontró el rol.');
    }
    $permissions = admin_permissions($code, $record['permissions']);
}

$protected = in_array($code, ['superadmin', 'admin', 'agent'], true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mode || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $name = trim(account_text($_POST, 'name'));
    $description = trim(account_text($_POST, 'description'));
    $requested = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : [];
    $requested = array_filter($requested, 'is_string');
    $selection = array_values(array_intersect(array_keys(ADMIN_PERMISSIONS), $requested));
    if (in_array('tickets.write', $selection, true) && !in_array('tickets.read', $selection, true)) {
        $selection[] = 'tickets.read';
    }

    try {
        if ($mode !== 'new' && ($code === 'superadmin' || ($mode === 'delete' && $protected))) {
            throw new DomainException('Este rol del sistema está protegido.');
        }
        if ($mode !== 'delete' && ($name === '' || mb_strlen($name) > 80 || mb_strlen($description) > 255)) {
            throw new DomainException('Escribe un nombre válido y una descripción de hasta 255 caracteres.');
        }
        $encoded = json_encode($selection, JSON_THROW_ON_ERROR);

        admin_access_transaction($pdo, (int)$_SESSION['admin_id'], static function () use ($pdo, $mode, $code, $name, $description, $encoded): void {
            if ($mode === 'new') {
                $insert = $pdo->prepare('INSERT INTO admin_roles (code, name, description, permissions) VALUES (?, ?, ?, ?)');
                $insert->execute(['custom_' . bin2hex(random_bytes(8)), $name, $description, $encoded]);
                return;
            }

            $lock = $pdo->prepare('SELECT code FROM admin_roles WHERE code = ? FOR UPDATE');
            $lock->execute([$code]);
            if (!$lock->fetchColumn()) {
                throw new DomainException('El rol ya no existe.');
            }
            if ($mode === 'edit') {
                $update = $pdo->prepare('UPDATE admin_roles SET name = ?, description = ?, permissions = ? WHERE code = ?');
                $update->execute([$name, $description, $encoded, $code]);
                return;
            }

            $assigned = $pdo->prepare('SELECT 1 FROM users_admin WHERE role = ? LIMIT 1');
            $assigned->execute([$code]);
            if ($assigned->fetchColumn()) {
                throw new DomainException('Reasigna a los usuarios de este rol antes de eliminarlo.');
            }
            $expired = $pdo->prepare('DELETE FROM admin_account_links WHERE role = ? AND expires_at <= NOW()');
            $expired->execute([$code]);
            $invited = $pdo->prepare('SELECT 1 FROM admin_account_links WHERE role = ? LIMIT 1');
            $invited->execute([$code]);
            if ($invited->fetchColumn()) {
                throw new DomainException('Este rol tiene una invitación vigente. Podrás eliminarlo cuando se use o caduque.');
            }
            $delete = $pdo->prepare('DELETE FROM admin_roles WHERE code = ?');
            $delete->execute([$code]);
        });

        $_SESSION['roles_notice'] = match ($mode) {
            'new' => 'Rol creado.', 'edit' => 'Rol actualizado.', 'delete' => 'Rol eliminado.',
        };
        header('Location: roles.php', true, 303);
        exit;
    } catch (Throwable $exception) {
        $error = admin_access_error($exception, 'Ya existe un rol con ese nombre.', 'No fue posible guardar el cambio del rol.');
        if ($code !== 'superadmin' && $mode !== 'delete') {
            $record = ['name' => $name, 'description' => $description];
            $permissions = $selection;
        }
    }
}

$list = $mode === '' ? $pdo->query('SELECT r.code, r.name, r.description, r.permissions,
    (SELECT COUNT(*) FROM users_admin u WHERE u.role = r.code AND u.deleted_at IS NULL) AS users
    FROM admin_roles r ORDER BY r.name')->fetchAll() : [];
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
include 'layouts/head.php';
include 'layouts/sidebar.php';
?>
<main class="main-content">
    <?php include 'layouts/topnav.php'; ?>
    <?php if ($notice): ?><p class="access-notice" role="status"><?= $escape($notice) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="access-notice access-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>

    <?php if ($mode === ''): ?>
        <div class="admin-intro">
            <p>Define los módulos y acciones disponibles para cada rol.</p>
            <div class="access-actions">
                <a href="users.php" class="btn btn-outline">Ver usuarios</a>
                <a href="roles.php?mode=new" class="btn btn-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> Nuevo rol</a>
            </div>
        </div>
        <div class="card-table" role="region" aria-label="Roles del panel" tabindex="0">
            <table class="mobile-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Rol</th><th role="columnheader" scope="col">Permisos</th><th role="columnheader" scope="col">Usuarios</th><th role="columnheader" scope="col">Acciones</th></tr></thead>
                <tbody role="rowgroup">
                    <?php foreach ($list as $role): ?>
                        <tr role="row">
                            <td role="cell" data-label="Rol"><strong><?= $escape($role['name']) ?></strong><?php if ($role['description'] !== ''): ?><div class="module-note"><?= $escape($role['description']) ?></div><?php endif; ?></td>
                            <td role="cell" data-label="Permisos"><?= $role['code'] === 'superadmin' ? 'Acceso completo' : count(admin_permissions($role['code'], $role['permissions'])) . ' de ' . count(ADMIN_PERMISSIONS) ?></td>
                            <td role="cell" data-label="Usuarios"><a href="users.php?role=<?= $escape($role['code']) ?>" class="radicado-link"><?= (int)$role['users'] ?> cuentas</a></td>
                            <td role="cell" data-label="Acciones"><div class="access-actions">
                                <a class="btn btn-outline" href="roles.php?mode=edit&amp;role=<?= $escape($role['code']) ?>"><?= $role['code'] === 'superadmin' ? 'Ver permisos' : 'Editar' ?></a>
                                <?php if (!in_array($role['code'], ['superadmin', 'admin', 'agent'], true)): ?>
                                    <a class="btn btn-outline" href="roles.php?mode=delete&amp;role=<?= $escape($role['code']) ?>">Eliminar</a>
                                <?php endif; ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?php $read_only = $mode !== 'new' && ($code === 'superadmin' || ($mode === 'delete' && $protected)); ?>
        <section class="card access-editor" aria-labelledby="role-editor-title">
            <h2 id="role-editor-title" class="card-header-title"><?= match ($mode) { 'new' => 'Nuevo rol', 'edit' => $read_only ? 'Permisos de Superadministrador' : 'Editar rol', 'delete' => 'Eliminar rol' } ?></h2>
            <form class="access-form" method="post" action="roles.php?mode=<?= $mode ?>&amp;role=<?= $escape($code) ?>">
                <?= csrf_input() ?>
                <?php if ($mode === 'delete'): ?>
                    <p><?= $read_only ? 'Este rol está protegido.' : 'Se eliminará el rol ' ?><strong><?= $read_only ? '' : $escape($record['name']) ?></strong><?= $read_only ? '' : ' si no tiene usuarios ni invitaciones vigentes.' ?></p>
                <?php else: ?>
                    <div class="form-group"><label for="role-name">Nombre del rol</label><input class="form-control" name="name" id="role-name" maxlength="80" value="<?= $escape($record['name']) ?>"<?= $read_only ? ' readonly' : ' required' ?>></div>
                    <div class="form-group"><label for="role-description">Descripción (opcional)</label><textarea class="form-control" name="description" id="role-description" maxlength="255" rows="2"<?= $read_only ? ' readonly' : '' ?>><?= $escape($record['description']) ?></textarea></div>
                    <fieldset class="permissions-list">
                        <legend>Permisos del panel</legend>
                        <?php foreach (ADMIN_PERMISSIONS as $key => $label): ?>
                            <label><input type="checkbox" name="permissions[]" value="<?= $key ?>"<?= in_array($key, $permissions, true) ? ' checked' : '' ?><?= $read_only ? ' disabled' : '' ?>> <?= $label ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="module-note"><?= $read_only ? 'También administra usuarios, roles e invitaciones.' : 'Responder solicitudes incluye permiso para consultarlas.' ?></p>
                <?php endif; ?>
                <div class="access-actions">
                    <?php if (!$read_only): ?><button type="submit" class="btn <?= $mode === 'delete' ? 'btn-danger' : 'btn-primary' ?>"><?= $mode === 'delete' ? 'Confirmar eliminación' : 'Guardar rol' ?></button><?php endif; ?>
                    <a href="roles.php" class="btn btn-outline"><?= $read_only ? 'Volver a roles' : 'Cancelar' ?></a>
                </div>
            </form>
        </section>
    <?php endif; ?>
<?php include 'layouts/footer.php'; ?>
