<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_admin('superadmin');
send_security_headers(true);

$page_title = 'Usuarios';
$actor = (int)$_SESSION['admin_id'];
$error = '';
$notice = $_SESSION['users_notice'] ?? '';
unset($_SESSION['users_notice']);

$roles = $pdo->query("SELECT code, name FROM admin_roles ORDER BY FIELD(code, 'superadmin', 'admin', 'agent') = 0, name")->fetchAll(PDO::FETCH_KEY_PAIR);
$mode = match ($_GET['mode'] ?? '') {
    'new' => 'new', 'edit' => 'edit', 'delete' => 'delete', default => '',
};
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$user = ['id' => 0, 'name' => '', 'email' => '', 'role' => 'agent'];
if (in_array($mode, ['edit', 'delete'], true)) {
    $query = $pdo->prepare('SELECT id, name, email, role FROM users_admin WHERE id = ? AND deleted_at IS NULL');
    $query->execute([$id ?: 0]);
    $user = $query->fetch();
    if (!$user) {
        http_response_code(404);
        exit('No se encontró el usuario.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mode || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }
    $name = trim(account_text($_POST, 'name'));
    $email = strtolower(trim(account_text($_POST, 'email')));
    $role = account_text($_POST, 'role');
    $password = account_text($_POST, 'password');
    $target = (int)$user['id'];

    try {
        if ($mode === 'delete' && $target === $actor) {
            throw new DomainException('No puedes eliminar la cuenta con la que estás en sesión.');
        }
        if ($mode !== 'delete' && ($name === '' || mb_strlen($name) > 100 || strlen($email) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($roles[$role])
            || (($mode === 'new' || $password !== '') && !account_password_is_valid($password)))) {
            throw new DomainException('Revisa el nombre, el correo, el rol y la contraseña.');
        }
        $password_hash = $mode !== 'delete' && $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;

        admin_access_transaction($pdo, $actor, static function () use ($pdo, $mode, $actor, $target, $name, $email, $role, $password_hash): void {
            if ($mode === 'new') {
                $statement = $pdo->prepare('INSERT INTO users_admin (name, email, role, password) VALUES (?, ?, ?, ?)');
                $statement->execute([$name, $email, $role, $password_hash]);
                return;
            }

            $find = $pdo->prepare('SELECT role FROM users_admin WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $find->execute([$target]);
            $current_role = $find->fetchColumn();
            if (!$current_role) {
                throw new DomainException('El usuario ya no está disponible.');
            }

            if ($mode === 'delete') {
                // Retain the record referenced by historical replies and release the login email.
                $deactivate = $pdo->prepare("UPDATE users_admin SET deleted_at = NOW(), role = 'agent', email = ? WHERE id = ?");
                $deactivate->execute(['retired-' . $target . '-' . bin2hex(random_bytes(8)) . '@account.invalid', $target]);
                return;
            }

            if ($target === $actor && $role !== $current_role) {
                throw new DomainException('No puedes cambiar el rol de tu propia cuenta.');
            }
            $update = $pdo->prepare('UPDATE users_admin SET name = ?, email = ?, role = ?, password = COALESCE(?, password) WHERE id = ?');
            $update->execute([$name, $email, $role, $password_hash, $target]);
        });

        if ($target === $actor && $password_hash !== null) {
            session_regenerate_id(true);
            $_SESSION['admin_credential'] = hash('sha256', $password_hash);
        }
        $_SESSION['users_notice'] = match ($mode) {
            'new' => 'Usuario creado.', 'edit' => 'Usuario actualizado.', 'delete' => 'Usuario eliminado del panel.',
        };
        header('Location: users.php', true, 303);
        exit;
    } catch (Throwable $exception) {
        $error = admin_access_error($exception, 'Ya existe una cuenta con ese correo.', 'No fue posible guardar el cambio. Comprueba que el rol siga disponible.');
        if ($mode !== 'delete') {
            $user = ['id' => $target, 'name' => $name, 'email' => $email, 'role' => $target === $actor ? $user['role'] : $role];
        }
    }
}

$search = mb_substr(trim(account_text($_GET, 'search')), 0, 100);
$filter = account_text($_GET, 'role');
$filter = isset($roles[$filter]) ? $filter : '';
$users = [];
if ($mode === '') {
    $where = ['u.deleted_at IS NULL'];
    $params = [];
    if ($search !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
        $params = ["%$search%", "%$search%"];
    }
    if ($filter !== '') {
        $where[] = 'u.role = ?';
        $params[] = $filter;
    }

    $statement = $pdo->prepare('SELECT u.id, u.name, u.email, u.created_at, r.name AS role_name
        FROM users_admin u JOIN admin_roles r ON r.code = u.role
        WHERE ' . implode(' AND ', $where) . ' ORDER BY u.name, u.id');
    $statement->execute($params);
    $users = $statement->fetchAll();
}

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
            <p>Administra las cuentas que pueden acceder al panel.</p>
            <div class="access-actions">
                <a class="btn btn-outline" href="roles.php">Ver roles y permisos</a>
                <a class="btn btn-outline" href="invite_user.php">Invitar personal</a>
                <a class="btn btn-primary" href="users.php?mode=new"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Nuevo usuario</a>
            </div>
        </div>
        <div class="card filter-panel">
            <form class="filters-bar" method="get" action="users.php" data-admin-get>
                <div class="filter-field filter-search"><label for="user-search">Nombre o correo</label><input type="search" class="form-control" name="search" id="user-search" value="<?= $escape($search) ?>" maxlength="100"></div>
                <div class="filter-field"><label for="user-role-filter">Rol</label><select class="form-control" name="role" id="user-role-filter">
                    <option value="">Todos</option>
                    <?php foreach ($roles as $code => $label): ?><option value="<?= $escape($code) ?>"<?= $code === $filter ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?>
                </select></div>
                <button type="submit" class="btn btn-primary">Buscar</button>
                <?php if ($search !== '' || $filter !== ''): ?><a class="btn btn-outline" href="users.php">Limpiar</a><?php endif; ?>
            </form>
        </div>
        <div class="card-table" role="region" aria-label="Usuarios del panel" tabindex="0">
            <table class="mobile-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Usuario</th><th role="columnheader" scope="col">Correo</th><th role="columnheader" scope="col">Rol</th><th role="columnheader" scope="col">Fecha de alta</th><th role="columnheader" scope="col">Acciones</th></tr></thead>
                <tbody role="rowgroup">
                    <?php if (!$users): ?><tr role="row"><td role="cell" colspan="5" class="admin-empty">No hay usuarios que coincidan con los filtros.</td></tr><?php endif; ?>
                    <?php foreach ($users as $row): ?>
                        <tr role="row">
                            <td role="cell" data-label="Usuario"><strong><?= $escape($row['name']) ?></strong><?= (int)$row['id'] === $actor ? ' (tú)' : '' ?></td>
                            <td role="cell" data-label="Correo"><?= $escape($row['email']) ?></td>
                            <td role="cell" data-label="Rol"><span class="status-badge bg-resolved"><?= $escape($row['role_name']) ?></span></td>
                            <td role="cell" data-label="Alta"><?= $row['created_at'] ? date('d/m/Y', strtotime($row['created_at'])) : '—' ?></td>
                            <td role="cell" data-label="Acciones"><div class="access-actions">
                                <a class="btn btn-outline" href="users.php?mode=edit&amp;id=<?= (int)$row['id'] ?>">Editar</a>
                                <?php if ((int)$row['id'] !== $actor): ?><a class="btn btn-outline" href="users.php?mode=delete&amp;id=<?= (int)$row['id'] ?>">Eliminar</a><?php endif; ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <section class="card access-editor" aria-labelledby="user-editor-title">
            <h2 class="card-header-title" id="user-editor-title"><?= match ($mode) { 'new' => 'Nuevo usuario', 'edit' => 'Editar usuario', 'delete' => 'Eliminar usuario' } ?></h2>
            <form method="post" class="access-form" action="users.php?mode=<?= $mode ?>&amp;id=<?= (int)$user['id'] ?>">
                <?= csrf_input() ?>
                <?php if ($mode === 'delete'): ?>
                    <p>La cuenta de <strong><?= $escape($user['name']) ?></strong> perderá el acceso al panel. Se conservarán sus respuestas en el historial de PQR.</p>
                <?php else: ?>
                    <div class="form-group"><label for="user-name">Nombre completo</label><input class="form-control" name="name" id="user-name" maxlength="100" value="<?= $escape($user['name']) ?>" required></div>
                    <div class="form-group"><label for="user-email">Correo electrónico</label><input class="form-control" type="email" name="email" id="user-email" maxlength="100" value="<?= $escape($user['email']) ?>" required></div>
                    <div class="form-group"><label for="user-role">Rol</label>
                        <?php if ((int)$user['id'] === $actor): ?>
                            <input type="hidden" name="role" value="<?= $escape($user['role']) ?>">
                            <input class="form-control" id="user-role" value="<?= $escape($roles[$user['role']]) ?>" readonly>
                        <?php else: ?>
                            <select class="form-control" name="role" id="user-role" required>
                                <?php foreach ($roles as $code => $label): ?><option value="<?= $escape($code) ?>"<?= $code === $user['role'] ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="user-password"><?= $mode === 'new' ? 'Contraseña' : 'Nueva contraseña (opcional)' ?></label>
                        <input type="password" name="password" class="form-control" id="user-password" minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="user-password-hint"<?= $mode === 'new' ? ' required' : '' ?>>
                        <p id="user-password-hint" class="module-note"><?= $mode === 'new' ? 'Debe tener al menos 12 caracteres.' : 'Déjala vacía para conservar la contraseña actual.' ?></p>
                    </div>
                <?php endif; ?>
                <div class="access-actions">
                    <button class="btn <?= $mode === 'delete' ? 'btn-danger' : 'btn-primary' ?>" type="submit"<?= $mode === 'delete' && (int)$user['id'] === $actor ? ' disabled' : '' ?>><?= $mode === 'delete' ? 'Confirmar eliminación' : 'Guardar usuario' ?></button>
                    <a class="btn btn-outline" href="users.php">Cancelar</a>
                </div>
            </form>
        </section>
    <?php endif; ?>
<?php include 'layouts/footer.php'; ?>
