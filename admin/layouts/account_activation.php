<?php
if (!isset($account_action)) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/admin_accounts.php';
send_security_headers(true);
header('Referrer-Policy: no-referrer');

$registering = $account_action === 'invite';
$account_title = $registering ? 'Activa tu cuenta' : 'Restablecer contraseña';
$account_description = $registering
    ? 'Crea tu cuenta con la invitación de un superadministrador de Compulago.'
    : 'Crea una contraseña nueva con el enlace que recibiste por correo.';
$error = '';
$token = '';
$name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim(account_text($_POST, 'token'));
    $name = trim(account_text($_POST, 'name'));
    $password = account_text($_POST, 'password');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'La solicitud venció. Inténtalo de nuevo.';
    } elseif (!rate_limit('admin-activation-' . $account_action, client_ip(), 15, 900)) {
        $error = 'Demasiados intentos. Vuelve a intentarlo más tarde.';
    } elseif ($registering && ($name === '' || mb_strlen($name) > 100)) {
        $error = 'Escribe tu nombre completo.';
    } elseif (!account_password_is_valid($password) || $password !== account_text($_POST, 'confirm_password')) {
        $error = 'Usa entre 12 y 72 bytes para la contraseña y verifica que ambas coincidan.';
    } else {
        try {
            if (!consume_account_link($pdo, $token, $account_action, $password, $name)) {
                $error = 'No se pudo usar el código. Comprueba que esté vigente' . ($registering ? '.' : ' y elige una contraseña diferente.');
            } else {
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['account_notice'] = $registering ? 'Cuenta activada. Ya puedes iniciar sesión.' : 'Contraseña restablecida. Inicia sesión con tu nueva contraseña.';
                header('Location: login.php', true, 303);
                exit;
            }
        } catch (Throwable $exception) {
            error_log('Admin account link could not be used: ' . get_class($exception));
            $error = 'El servicio no está disponible en este momento. Inténtalo más tarde.';
        }
    }
}

require __DIR__ . '/account_head.php';
?>
<form class="login-form" method="post">
    <?= csrf_input() ?>
    <div class="login-field" id="account-token-field">
        <label for="account-token">Código <?= $registering ? 'de invitación' : 'de recuperación' ?></label>
        <input type="text" name="token" id="account-token" maxlength="64" value="<?= $escape(account_link_digest($token) ? $token : '') ?>" autocomplete="off" required>
    </div>
    <?php if ($registering): ?>
        <div class="login-field">
            <label for="account-name">Nombre completo</label>
            <input type="text" name="name" id="account-name" value="<?= $escape($name) ?>" maxlength="100" autocomplete="name" required>
        </div>
    <?php endif; ?>
    <?php require __DIR__ . '/new_password_fields.php'; ?>
    <button type="submit" class="login-submit"><?= $registering ? 'Activar cuenta' : 'Guardar contraseña' ?></button>
</form>
<?php if (!$registering): ?><a class="login-back" href="forgot_password.php">Solicitar otro enlace</a><?php endif; ?>
<?php require __DIR__ . '/account_footer.php'; ?>
