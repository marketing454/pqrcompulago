<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_admin();
send_security_headers(true);
header('Referrer-Policy: no-referrer');

$account_title = 'Cambiar contraseña';
$account_description = 'Confirma tu contraseña actual para actualizar el acceso al panel.';
$account_back = 'settings.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = account_text($_POST, 'current_password');
    $password = account_text($_POST, 'password');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'La solicitud venció. Inténtalo de nuevo.';
    } elseif (!rate_limit('admin-change-password', (string)$_SESSION['admin_id'], 8, 900)) {
        $error = 'Demasiados intentos. Vuelve a intentarlo más tarde.';
    } elseif (!account_password_is_valid($password) || $password !== account_text($_POST, 'confirm_password')) {
        $error = 'Usa al menos 12 caracteres y verifica que ambas contraseñas coincidan.';
    } else {
        $statement = $pdo->prepare('SELECT password FROM users_admin WHERE id = ? AND deleted_at IS NULL');
        $statement->execute([$_SESSION['admin_id']]);
        $old_hash = $statement->fetchColumn();
        if (!$old_hash || str_contains($current, "\0") || !password_verify($current, $old_hash)) {
            $error = 'La contraseña actual no coincide.';
        } elseif (password_verify($password, $old_hash)) {
            $error = 'Elige una contraseña diferente a la actual.';
        } else {
            $new_hash = password_hash($password, PASSWORD_DEFAULT);
            $update = $pdo->prepare('UPDATE users_admin SET password = ? WHERE id = ? AND deleted_at IS NULL AND CAST(password AS BINARY) = CAST(? AS BINARY)');
            $update->execute([$new_hash, $_SESSION['admin_id'], $old_hash]);
            if ($update->rowCount() === 1) {
                session_regenerate_id(true);
                $_SESSION['admin_credential'] = hash('sha256', $new_hash);
                reset_rate_limit('admin-change-password', (string)$_SESSION['admin_id']);
                $_SESSION['password_changed'] = true;
                header('Location: change_password.php', true, 303);
                exit;
            }
            $error = 'La contraseña se actualizó en otra sesión. Vuelve a iniciar sesión.';
        }
    }
}

$notice = !empty($_SESSION['password_changed']) ? 'Contraseña actualizada.' : '';
unset($_SESSION['password_changed']);
require __DIR__ . '/layouts/account_head.php';
?>
<form class="login-form" method="post">
    <?= csrf_input() ?>
    <div class="login-field">
        <label for="current-password">Contraseña actual</label>
        <input name="current_password" id="current-password" type="password" autocomplete="current-password" required>
    </div>
    <?php require __DIR__ . '/layouts/new_password_fields.php'; ?>
    <button type="submit" class="login-submit">Guardar contraseña</button>
</form>
<?php require __DIR__ . '/layouts/account_footer.php'; ?>
