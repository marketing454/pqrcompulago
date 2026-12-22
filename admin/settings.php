<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
require_once __DIR__ . '/../includes/Mailer.php';

$page_title = 'Configuración';
$config = ['Organización' => 'Compulago S.A.S.', 'Dirección del portal' => SITE_URL, 'Alerta de seguimiento' => '48 horas'];
$mail_status = 'Sin configurar';
$mail_ready = false;
if (admin_can('settings')) {
    try {
        $resend_configured = ResendMail::settings() !== null;
        $mail_ready = $resend_configured || Mailer::smtpConfigured();
        $mail_status = $resend_configured ? 'Resend API configurada' : ($mail_ready ? 'SMTP configurado' : 'Sin configurar');
    } catch (Throwable $exception) {
        $mail_status = 'Configuración no disponible';
    }
}
$whatsapp_enabled = WHATSAPP_TOKEN !== '' && WHATSAPP_PHONE_ID !== '';

include 'layouts/head.php';
include 'layouts/sidebar.php';
?>
<main class="main-content">
    <?php include 'layouts/topnav.php'; ?>

    <section class="card" aria-labelledby="settings-account">
        <div class="card-header-flex settings-account-header">
            <div>
                <h2 class="card-header-title" id="settings-account">Mi cuenta</h2>
                <p class="module-note">Actualiza la contraseña con la que entras al panel.</p>
            </div>
            <a href="change_password.php" class="btn btn-primary" target="_blank" rel="noopener noreferrer" aria-label="Cambiar contraseña (abre en otra pestaña)">
                Cambiar contraseña <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
            </a>
        </div>
    </section>

    <?php if (admin_can('settings')): ?>
    <div class="module-grid">
        <section class="card" aria-labelledby="settings-platform">
            <header class="card-header-flex"><h2 class="card-header-title" id="settings-platform">Plataforma</h2></header>
            <dl class="settings-list">
                <?php foreach ($config as $label => $value): ?>
                    <div><dt><?= $label ?></dt><dd><?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
        <section class="card" aria-labelledby="settings-channels">
            <header class="card-header-flex"><h2 class="card-header-title" id="settings-channels">Canales de notificación</h2></header>
            <dl class="settings-list">
                <div>
                    <dt>Correo electrónico</dt>
                    <dd class="settings-email">
                        <span class="status-badge <?= $mail_ready ? 'bg-resolved' : 'bg-danger' ?>"><?= $mail_status ?></span>
                        <?php if (($_SESSION['admin_role'] ?? '') === 'superadmin'): ?>
                            <a href="resend_settings.php" class="btn btn-outline">Configurar Resend <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                            <a href="resend_settings.php#pqr-email-notifications" class="btn btn-outline">Destinatarios de nuevas PQR</a>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt>WhatsApp</dt>
                    <dd><span class="status-badge <?= $whatsapp_enabled ? 'bg-resolved' : 'bg-danger' ?>"><?= $whatsapp_enabled ? 'Configurado' : 'Sin configurar' ?></span></dd>
                </div>
            </dl>
        </section>
    </div>
    <?php endif; ?>
<?php include 'layouts/footer.php'; ?>
