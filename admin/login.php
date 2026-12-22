<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isset($_SESSION['admin_id'], $_SESSION['admin_credential'])) {
    require_admin();
    header('Location: ' . admin_home());
    exit;
}

$error = '';
$account_notice = $_SESSION['account_notice'] ?? '';
unset($_SESSION['account_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Solicitud no válida. Inténtalo de nuevo.';
    } else {
        $email_value = $_POST['email'] ?? '';
        $password_value = $_POST['password'] ?? '';
        $email = is_string($email_value) ? strtolower(trim($email_value)) : '';
        $password = is_string($password_value) ? $password_value : '';

        $ip_allowed = rate_limit('admin-login-ip', client_ip(), 5, 900);
        $account_allowed = rate_limit('admin-login-account', $email ?: 'unknown', 5, 900);

        if (!$ip_allowed || !$account_allowed) {
            $error = 'Demasiados intentos. Inténtalo de nuevo más tarde.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Credenciales inválidas. Inténtalo de nuevo.';
        } else {
            try {
                $stmt = $pdo->prepare('SELECT u.id, u.name, u.password, u.role, r.permissions
                    FROM users_admin u JOIN admin_roles r ON r.code = u.role WHERE u.email = ? AND u.deleted_at IS NULL LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && !str_contains($password, "\0") && password_verify($password, $user['password'])) {
                    reset_rate_limit('admin-login-ip', client_ip());
                    reset_rate_limit('admin-login-account', $email);
                    session_regenerate_id(true);
                    $_SESSION['admin_id'] = (int)$user['id'];
                    $_SESSION['admin_name'] = $user['name'];
                    $_SESSION['admin_role'] = $user['role'];
                    $_SESSION['admin_credential'] = hash('sha256', $user['password']);
                    $_SESSION['admin_permissions'] = admin_permissions($user['role'], $user['permissions']);
                    header('Location: ' . admin_home());
                    exit;
                }

                $error = 'Credenciales inválidas. Inténtalo de nuevo.';
            } catch (Throwable $e) {
                error_log('Admin login failed: ' . $e->getMessage());
                $error = 'No fue posible iniciar sesión. Inténtalo de nuevo.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso administrativo | Compulago</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../public/css/style.css">
    <link rel="stylesheet" href="../public/css/login.css">
    <script src="../public/js/login.js" defer></script>
</head>
<body class="admin-login">
    <main class="login-shell">
        <header class="login-brand">
            <img src="../public/images/compulago-logo.svg" width="589" height="127" alt="Compulago">
            <span>Gestión de PQR</span>
        </header>

        <section class="login-sheet" aria-labelledby="login-title">
            <header class="login-intro">
                <h1 id="login-title">Acceso administrativo</h1>
                <p>Inicia sesión con tu cuenta institucional.</p>
            </header>

            <?php if ($error): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($account_notice): ?>
                <p class="login-notice" role="status"><?= htmlspecialchars($account_notice, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="login-form" method="post">
                <?= csrf_input() ?>

                <div class="login-field">
                    <label for="email">Correo institucional</label>
                    <input type="email" name="email" id="email" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </div>

                <div class="login-field">
                    <label for="password">Contraseña</label>
                    <div class="login-password">
                        <input type="password" name="password" id="password" autocomplete="current-password" required>
                        <button type="button" class="login-toggle" id="passwordToggle" aria-controls="password" aria-label="Mostrar contraseña" hidden>Mostrar</button>
                    </div>
                </div>

                <button type="submit" class="login-submit">
                    Iniciar sesión
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                </button>
            </form>

            <nav class="login-links" aria-label="Ayuda de acceso">
                <a class="login-back" href="forgot_password.php">Olvidé mi contraseña</a>
                <a class="login-back" href="register.php">Tengo una invitación</a>
                <a class="login-back" href="../index.php">Volver al portal PQR</a>
            </nav>
        </section>
    </main>
</body>
</html>
