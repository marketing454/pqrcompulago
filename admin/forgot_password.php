<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
send_security_headers(true);
header('Referrer-Policy: no-referrer');

$account_title = 'Recuperar contraseña';
$account_description = 'Usa el correo institucional con el que accedes al panel.';
$notice = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(account_text($_POST, 'email')));
    if (!verify_csrf_token($_POST['csrf_token'] ?? null) || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un correo válido e inténtalo de nuevo.';
    } else {
        $ip_allowed = rate_limit('recovery-ip', client_ip(), 8, 900);
        $email_allowed = rate_limit('recovery-address', $email, 3, 1800);
        if ($ip_allowed && $email_allowed) {
            try {
                $queue = $pdo->prepare('INSERT INTO admin_recovery_queue (email) VALUES (?)');
                $queue->execute([$email]);
            } catch (Throwable $exception) {
                error_log('Unable to queue admin recovery: ' . get_class($exception));
            }
        }
        $notice = 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.';
    }
}

require __DIR__ . '/layouts/account_head.php';
?>
<?php if (!$notice): ?>
    <form class="login-form" method="post">
        <?= csrf_input() ?>
        <div class="login-field">
            <label for="recovery-email">Correo institucional</label>
            <input name="email" id="recovery-email" type="email" maxlength="100" autocomplete="email" required>
        </div>
        <button class="login-submit" type="submit">Enviar enlace</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/layouts/account_footer.php'; ?>
