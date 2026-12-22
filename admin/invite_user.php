<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_admin('superadmin');
send_security_headers(true);
header('Referrer-Policy: no-referrer');

$account_title = 'Invitar personal';
$account_description = 'Genera un enlace de activación para un miembro de tu equipo.';
$account_back = 'users.php';
$invite_url = '';
$error = '';
$invitable_roles = $pdo->query("SELECT code, name FROM admin_roles WHERE code <> 'superadmin' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(account_text($_POST, 'email')));
    $role = account_text($_POST, 'role');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'La solicitud venció. Inténtalo de nuevo.';
    } elseif (!rate_limit('admin-invite', (string)$_SESSION['admin_id'], 20, 900)) {
        $error = 'Demasiadas invitaciones. Vuelve a intentarlo más tarde.';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($invitable_roles[$role])) {
        $error = 'Verifica el correo institucional y el rol.';
    } else {
        try {
            $query = $pdo->prepare('SELECT 1 FROM users_admin WHERE email = ?');
            $query->execute([$email]);
            if ($query->fetchColumn()) {
                $error = 'Ya hay una cuenta con ese correo.';
            } else {
                $invite_url = create_account_link($pdo, $email, 'invite', $role, null);
            }
        } catch (Throwable $exception) {
            error_log('Admin invitation could not be created: ' . get_class($exception));
            $error = 'No fue posible generar la invitación.';
        }
    }
}
require __DIR__ . '/layouts/account_head.php';
?>
<?php if ($invite_url): ?>
    <div class="login-form">
        <div class="login-field">
            <label for="invite-url">Enlace de activación</label>
            <input id="invite-url" value="<?= $escape($invite_url) ?>" readonly>
        </div>
        <p class="login-notice">Comparte el enlace únicamente con la persona invitada. Vence en 24 horas y se puede usar una sola vez.</p>
    </div>
<?php else: ?>
    <form class="login-form" method="post">
        <?= csrf_input() ?>
        <div class="login-field">
            <label for="invite-email">Correo institucional</label>
            <input name="email" id="invite-email" type="email" maxlength="100" autocomplete="email" required>
        </div>
        <div class="login-field">
            <label for="invite-role">Rol</label>
            <select name="role" id="invite-role">
                <?php foreach ($invitable_roles as $code => $name): ?>
                    <option value="<?= $escape($code) ?>"><?= $escape($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="login-submit">Generar invitación</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/layouts/account_footer.php'; ?>
