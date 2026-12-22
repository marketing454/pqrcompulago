<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/Mailer.php';
require_admin('superadmin');

$page_title = 'Correo con Resend';
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$feedback = $_SESSION['resend_feedback'] ?? null;
unset($_SESSION['resend_feedback']);
$settings = null;

try {
    $settings = ResendMail::settings();
} catch (Throwable $exception) {
    $feedback = ['error', 'No se pudo leer la configuración privada de correo.'];
}

$fields = [
    'from_email' => $settings['from_email'] ?? MAIL_FROM_EMAIL,
    'from_name' => $settings['from_name'] ?? MAIL_FROM_NAME,
    'reply_to' => $settings['reply_to'] ?? MAIL_REPLY_TO,
];
$recipients = ['to' => '', 'cc' => ''];
try {
    $recipients = ResendMail::pqrRecipients();
} catch (Throwable $exception) {
    $feedback = ['error', 'No se pudieron leer los destinatarios de PQR.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    try {
        $action = $_POST['action'] ?? '';
        switch ($action) {
            case 'save':
                foreach ($fields as $field => $value) {
                    $fields[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
                }
                $apiKey = is_string($_POST['api_key'] ?? null) ? trim($_POST['api_key']) : '';
                if (!filter_var($fields['from_email'], FILTER_VALIDATE_EMAIL)
                    || ($fields['reply_to'] !== '' && !filter_var($fields['reply_to'], FILTER_VALIDATE_EMAIL))) {
                    throw new DomainException('Revisa las direcciones de correo del remitente y de respuesta.');
                }
                if ($fields['from_name'] === '' || mb_strlen($fields['from_name']) > 100
                    || preg_match('/[<>\x00-\x1f\x7f]/', $fields['from_name'])) {
                    throw new DomainException('Ingresa un nombre de remitente válido de hasta 100 caracteres.');
                }
                ResendMail::save($apiKey, $fields['from_email'], $fields['from_name'], $fields['reply_to']);
                $_SESSION['resend_feedback'] = ['success', 'Configuración guardada. Puedes probar la conexión con Resend.'];
                break;
            case 'test':
                if ($settings === null) {
                    throw new DomainException('Guarda la configuración antes de probar la conexión.');
                }
                if (!rate_limit('resend-test', (string)$_SESSION['admin_id'], 3, 300)) {
                    throw new DomainException('Alcanzaste el límite de pruebas. Inténtalo en unos minutos.');
                }
                $id = ResendMail::send($settings, 'delivered@resend.dev', 'Prueba de Compulago PQR',
                    '<p>Prueba de configuración de Compulago PQR.</p>', 'Prueba de configuración de Compulago PQR.');
                $_SESSION['resend_feedback'] = ['success', 'Resend aceptó la prueba. ID del correo: ' . $id];
                break;
            case 'save_pqr_recipients':
                foreach (['to', 'cc'] as $field) {
                    $recipients[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
                }
                ResendMail::savePqrRecipients($recipients['to'], $recipients['cc']);
                $_SESSION['resend_feedback'] = ['success', $recipients['to'] === ''
                    ? 'Avisos internos de PQR desactivados.'
                    : 'Destinatarios de nuevas PQR guardados.'];
                break;
            default:
                http_response_code(400);
                exit('Acción no válida.');
        }
        header('Location: resend_settings.php', true, 303);
        exit;
    } catch (DomainException $exception) {
        $feedback = ['error', $exception->getMessage()];
    } catch (Throwable $exception) {
        error_log('Resend configuration operation failed: ' . get_class($exception));
        $feedback = ['error', 'No se pudo completar la operación de correo.'];
    }
}

include 'layouts/head.php';
include 'layouts/sidebar.php';
?>
<main class="main-content">
    <?php include 'layouts/topnav.php'; ?>
    <a class="resend-back" href="settings.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Volver a configuración</a>

    <?php if ($feedback): ?>
        <p class="resend-feedback<?= $feedback[0] === 'error' ? ' is-error' : '' ?>" role="<?= $feedback[0] === 'error' ? 'alert' : 'status' ?>">
            <?= $escape($feedback[1]) ?>
        </p>
    <?php endif; ?>

    <div class="resend-grid">
        <section class="card resend-card" aria-labelledby="resend-connection">
            <header class="resend-card-heading">
                <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                <div>
                    <h2 class="card-header-title" id="resend-connection">Conexión con Resend</h2>
                    <p class="module-note">Envía confirmaciones, respuestas de solicitudes y enlaces de recuperación.</p>
                </div>
            </header>
            <form method="post" class="resend-form">
                <?= csrf_input() ?>
                <div class="resend-field">
                    <label for="resend-key">Clave API</label>
                    <input type="password" name="api_key" id="resend-key" class="form-control" autocomplete="new-password" maxlength="255"
                           placeholder="<?= $settings ? 'Clave guardada' : 're_…' ?>" aria-describedby="resend-key-help" <?= $settings ? '' : 'required' ?>>
                    <p class="module-note" id="resend-key-help"><?= $settings ? 'Deja este campo vacío para conservar la clave actual.' : 'Usa una clave con permiso de envío.' ?></p>
                </div>
                <div class="resend-field">
                    <label for="resend-from-name">Nombre del remitente</label>
                    <input type="text" id="resend-from-name" name="from_name" class="form-control" maxlength="100" value="<?= $escape($fields['from_name']) ?>" required>
                </div>
                <div class="resend-field">
                    <label for="resend-from-email">Correo del remitente</label>
                    <input type="email" id="resend-from-email" name="from_email" class="form-control" maxlength="254" value="<?= $escape($fields['from_email']) ?>" required>
                </div>
                <div class="resend-field">
                    <label for="resend-reply-to">Correo para recibir respuestas <span>(opcional)</span></label>
                    <input type="email" id="resend-reply-to" name="reply_to" class="form-control" maxlength="254" value="<?= $escape($fields['reply_to']) ?>">
                </div>
                <button type="submit" class="btn btn-primary" name="action" value="save">Guardar configuración</button>
            </form>
        </section>
        <section class="card resend-card" aria-labelledby="resend-test">
            <header class="resend-card-heading">
                <i class="fa-solid fa-plug" aria-hidden="true"></i>
                <div>
                    <h2 class="card-header-title" id="resend-test">Prueba de conexión</h2>
                    <p class="module-note"><?= $settings ? 'Clave guardada' : 'Clave pendiente de configurar' ?></p>
                </div>
            </header>
            <p>Verifica el dominio del remitente en Resend. La prueba usa el destinatario de simulación de Resend.</p>
            <form method="post">
                <?= csrf_input() ?>
                <button type="submit" class="btn btn-outline" name="action" value="test" <?= $settings ? '' : 'disabled' ?>>
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Probar conexión
                </button>
            </form>
            <a class="resend-back" href="https://resend.com/docs/dashboard/domains/introduction" target="_blank" rel="noopener noreferrer">Verificar un dominio <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
        </section>
        <section class="card resend-card resend-routing" id="pqr-email-notifications" aria-labelledby="pqr-routing-title">
            <header class="resend-card-heading">
                <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                <div>
                    <h2 class="card-header-title" id="pqr-routing-title">Destinatarios de nuevas PQR</h2>
                    <p class="module-note">Cada nueva solicitud genera un aviso interno con un enlace a su ficha.</p>
                </div>
            </header>
            <form method="post" class="resend-form">
                <?= csrf_input() ?>
                <div class="resend-recipient-fields">
                    <div class="resend-field">
                        <label for="pqr-recipient-to">Correo principal</label>
                        <input type="email" id="pqr-recipient-to" name="to" class="form-control" maxlength="254"
                               value="<?= $escape($recipients['to']) ?>" aria-describedby="pqr-recipient-help">
                    </div>
                    <div class="resend-field">
                        <label for="pqr-recipient-cc">Correo en copia <span>(opcional)</span></label>
                        <input type="email" id="pqr-recipient-cc" name="cc" class="form-control" maxlength="254"
                               value="<?= $escape($recipients['cc']) ?>">
                    </div>
                </div>
                <p class="module-note" id="pqr-recipient-help">Deja ambos campos vacíos para desactivar el aviso interno.</p>
                <button type="submit" class="btn btn-primary" name="action" value="save_pqr_recipients">Guardar destinatarios</button>
            </form>
        </section>
    </div>
<?php include 'layouts/footer.php'; ?>
