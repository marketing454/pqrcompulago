<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin(permission: 'tickets.read');

$is_preview = ($_GET['preview'] ?? '') === '1';
if ($is_preview) {
    send_security_headers(true);
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit;
    }
}

$ticket_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$ticket_id) {
    if ($is_preview) {
        http_response_code(404);
        exit('Solicitud no encontrada.');
    }
    header('Location: tickets.php');
    exit;
}

// Obtener datos del ticket
$stmt = $pdo->prepare("SELECT * FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$ticket = $stmt->fetch();

if (!$ticket) {
    http_response_code(404);
    exit('Ticket no encontrado.');
}

// Procesar Respuestas o Cambio de Estado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_permission('tickets.write');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    if (isset($_POST['update_status'])) {
        $new_status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
        $allowed_statuses = ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'];
        if (!in_array($new_status, $allowed_statuses, true)) {
            http_response_code(422);
            exit('Estado no válido.');
        }
        $stmt = $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $ticket_id]);
        $_SESSION['ticket_feedback'][$ticket_id] = 'status_updated';
    }
    
    $message_value = $_POST['message'] ?? '';
    if (isset($_POST['send_reply']) && is_string($message_value) && trim($message_value) !== '') {
        $message = trim($message_value);
        if (mb_strlen($message) > 10000) {
            http_response_code(422);
            exit('La respuesta supera el tamaño permitido.');
        }
        $is_internal = (($_POST['reply_visibility'] ?? '') === 'internal' || isset($_POST['is_internal'])) ? 1 : 0;
        
        $stmt = $pdo->prepare('INSERT INTO ticket_replies (ticket_id, user_id, message, is_internal, email_status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$ticket_id, $_SESSION['admin_id'], $message, $is_internal, $is_internal ? null : 'pending']);
        $reply_id = (int)$pdo->lastInsertId();
        $_SESSION['ticket_feedback'][$ticket_id] = 'note_saved';
        
        if (!$is_internal) {
            $reply_success = false;
            try {
                require_once __DIR__ . '/../includes/Mailer.php';
                $reply_success = Mailer::sendTicketReply($ticket['client_email'], $ticket['client_name'], $ticket['radicado'], $message);
            } catch (Throwable $e) {
                error_log('Ticket reply email failed for ' . $ticket['radicado'] . ': ' . $e->getMessage());
            }
            try {
                $delivery = $pdo->prepare('UPDATE ticket_replies SET email_status = ? WHERE id = ?');
                $delivery->execute([$reply_success ? 'accepted' : 'unconfirmed', $reply_id]);
            } catch (PDOException $exception) {
                error_log('Unable to record email submission for reply ' . $reply_id);
            }
            $_SESSION['ticket_feedback'][$ticket_id] = $reply_success ? 'email_accepted' : 'email_unconfirmed';

            try {
                require_once __DIR__ . '/../includes/WhatsAppService.php';
                WhatsAppService::sendTicketReplyNotification($ticket['client_phone'], $ticket['radicado']);
            } catch (Throwable $e) {
                error_log('WhatsApp reply notification failed for ' . $ticket['radicado'] . ': ' . $e->getMessage());
            }
        }
    }

    header('Location: view_ticket.php?id=' . $ticket_id . (isset($_POST['send_reply']) ? '#ticket-conversation' : ''), true, 303);
    exit;
}

// Obtener archivos adjuntos
$stmt = $pdo->prepare("SELECT * FROM ticket_files WHERE ticket_id = ?");
$stmt->execute([$ticket_id]);
$files = $stmt->fetchAll();

// Obtener respuestas (historial)
$stmt = $pdo->prepare("SELECT tr.*, u.name as user_name FROM ticket_replies tr LEFT JOIN users_admin u ON tr.user_id = u.id WHERE tr.ticket_id = ? ORDER BY tr.created_at ASC");
$stmt->execute([$ticket_id]);
$replies = $stmt->fetchAll();

if ($is_preview) {
    $reply_files = [];
    if ($replies) {
        $attachments = $pdo->prepare('SELECT f.id, f.reply_id, f.file_name FROM ticket_reply_files f
            INNER JOIN ticket_replies tr ON tr.id = f.reply_id WHERE tr.ticket_id = ? ORDER BY f.id');
        $attachments->execute([$ticket_id]);
        foreach ($attachments->fetchAll() as $attachment) {
            $reply_files[$attachment['reply_id']][] = $attachment;
        }
    }
    ob_start();
    include __DIR__ . '/layouts/ticket_preview.php';
    $preview = ob_get_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['html' => $preview], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

$page_title = "Solicitud " . $ticket['radicado'];
$topnav_heading = 'Gestión de solicitudes';
include 'layouts/head.php';
include 'layouts/sidebar.php';

// Limpieza de teléfono para WhatsApp
$wa_phone = preg_replace('/[^0-9]/', '', $ticket['client_phone']);

// Fechas formateadas en español
$timestamp = strtotime($ticket['created_at']);
$meses = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
$fecha_formateada = $timestamp ? date('j', $timestamp) . ' ' . $meses[(int)date('m', $timestamp) - 1] . ' ' . date('Y, H:i', $timestamp) : 'Sin registrar';
$escape_detail = static fn(?string $value): string => htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$initials = '';
foreach (array_slice(preg_split('/\s+/u', trim($ticket['client_name']), -1, PREG_SPLIT_NO_EMPTY), 0, 2) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$document_label = 'Documento';
$document_number = trim($ticket['client_document'] ?? '');
if (preg_match('/\A(Cédula de Ciudadanía|Cédula de Extranjería|NIT|Pasaporte)\s+(.+)\z/iu', $document_number, $document_parts)) {
    $document_label = mb_convert_case($document_parts[1], MB_CASE_LOWER, 'UTF-8');
    $document_label = $document_label === 'nit' ? 'NIT' : mb_strtoupper(mb_substr($document_label, 0, 1)) . mb_substr($document_label, 1);
    $document_number = $document_parts[2];
}
$phone_display = preg_match('/\A57(\d{3})(\d{3})(\d{4})\z/', $wa_phone, $phone_parts)
    ? '+57 ' . $phone_parts[1] . ' ' . $phone_parts[2] . ' ' . $phone_parts[3]
    : $ticket['client_phone'];
$status_style = ['Abierto' => 'open', 'En Proceso' => 'working', 'Resuelto' => 'resolved'][$ticket['status']] ?? 'closed';
$can_update_ticket = admin_can('tickets.write');
$ticket_feedback = $_SESSION['ticket_feedback'][$ticket_id] ?? '';
unset($_SESSION['ticket_feedback'][$ticket_id]);
$reply_feedback = [
    'note_saved' => 'Nota interna guardada.',
    'email_accepted' => 'Respuesta guardada. El proveedor de correo aceptó el envío.',
    'email_unconfirmed' => 'Respuesta guardada. El envío por correo quedó sin confirmar.',
];
?>

<main class="main-content ticket-detail">
    <?php include 'layouts/topnav.php'; ?>

    <?php if ($ticket_feedback === 'status_updated'): ?>
        <p class="resend-feedback" role="status">Estado actualizado a <strong><?= $escape_detail($ticket['status']) ?></strong>.</p>
    <?php endif; ?>

    <a href="tickets.php" class="ticket-detail-back"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Volver a solicitudes</a>

    <section class="ticket-hero-banner" aria-labelledby="ticket-reference">
        <header class="ticket-hero-header">
            <div class="ticket-hero-identity">
                <p>Solicitud de <?= $escape_detail(mb_strtolower($ticket['type'])) ?></p>
                <div class="ticket-hero-id-row">
                    <h2 id="ticket-reference"><?= $escape_detail($ticket['radicado']) ?></h2>
                    <button type="button" class="ticket-copy" data-ticket-copy aria-label="Copiar radicado" title="Copiar radicado" hidden>
                        <i class="fa-regular fa-copy" aria-hidden="true"></i>
                    </button>
                    <?php if (!$can_update_ticket): ?>
                        <span class="ticket-hero-status ticket-status-<?= $status_style ?>"><?= $escape_detail($ticket['status']) ?></span>
                    <?php endif; ?>
                    <span id="ticket-copy-status" class="ticket-copy-status" role="status"></span>
                </div>
            </div>
            <div class="ticket-hero-tools">
                <div class="ticket-hero-date">
                    <p><i class="fa-regular fa-calendar" aria-hidden="true"></i> Fecha de radicación</p>
                    <time<?= $timestamp ? ' datetime="' . date('c', $timestamp) . '"' : '' ?>><?= $escape_detail($fecha_formateada) ?></time>
                </div>
                <?php if ($can_update_ticket): ?>
                    <form method="POST" class="ticket-hero-status-form">
                        <?= csrf_input() ?>
                        <label for="ticket-status">Estado de la solicitud</label>
                        <div class="ticket-hero-status-controls">
                            <div class="ticket-hero-status-field">
                                <select id="ticket-status" name="status">
                                    <option value="Abierto" <?= $ticket['status'] === 'Abierto' ? 'selected' : '' ?>>Abierto</option>
                                    <option value="En Proceso" <?= $ticket['status'] === 'En Proceso' ? 'selected' : '' ?>>En proceso</option>
                                    <option value="Resuelto" <?= $ticket['status'] === 'Resuelto' ? 'selected' : '' ?>>Resuelto</option>
                                    <option value="Cerrado" <?= $ticket['status'] === 'Cerrado' ? 'selected' : '' ?>>Cerrado</option>
                                </select>
                            </div>
                            <button type="submit" name="update_status" class="ticket-hero-status-save">
                                <i class="fa-solid fa-check" aria-hidden="true"></i> Guardar
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </header>

        <div class="ticket-hero-body">
            <div class="ticket-hero-client">
                <div class="ticket-hero-person">
                    <span class="ticket-hero-avatar" aria-hidden="true"><?= $escape_detail($initials) ?></span>
                    <div><p class="ticket-hero-label">Cliente</p><strong class="ticket-hero-name"><?= $escape_detail($ticket['client_name']) ?></strong></div>
                </div>
                <dl class="ticket-hero-fields">
                    <div><dt><?= $escape_detail($document_label) ?></dt><dd><?= $escape_detail($document_number !== '' ? $document_number : 'Sin registrar') ?></dd></div>
                    <div><dt>Ubicación</dt><dd><?= $escape_detail($ticket['ciudad'] ?: ($ticket['department'] ?: 'Sin registrar')) ?></dd></div>
                </dl>
            </div>

            <ul class="ticket-hero-contacts">
                <li>
                    <span class="ticket-contact-icon" aria-hidden="true"><i class="fa-regular fa-envelope"></i></span>
                    <div><p class="ticket-hero-label">Correo electrónico</p><strong><?= $escape_detail($ticket['client_email'] ?: 'Sin registrar') ?></strong></div>
                    <?php if (filter_var($ticket['client_email'], FILTER_VALIDATE_EMAIL)): ?>
                        <a href="mailto:<?= $escape_detail($ticket['client_email']) ?>" class="ticket-contact-button">Enviar correo <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </li>
                <li>
                    <span class="ticket-contact-icon" aria-hidden="true"><i class="fa-solid fa-phone"></i></span>
                    <div><p class="ticket-hero-label">WhatsApp / Teléfono</p><strong><?= $escape_detail($phone_display ?: 'Sin registrar') ?></strong></div>
                    <?php if ($wa_phone !== ''): ?>
                        <a href="https://wa.me/<?= $wa_phone ?>" class="ticket-contact-button ticket-contact-primary" target="_blank" rel="noopener noreferrer">Abrir WhatsApp <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
    </section>

    <section class="ticket-request-card" aria-labelledby="ticket-request-title">
        <div class="ticket-request-content">
            <header class="ticket-request-header">
                <h2 id="ticket-request-title">Descripción</h2>
                <p class="ticket-request-date">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    Ingreso: <?php if ($timestamp !== false): ?>
                        <time datetime="<?= date(DATE_ATOM, $timestamp) ?>"><?= $escape_detail($fecha_formateada) ?></time>
                    <?php else: ?>
                        <?= $escape_detail($fecha_formateada) ?>
                    <?php endif; ?>
                </p>
            </header>
            <div class="ticket-request-description"><?= $escape_detail($ticket['description']) ?></div>
            <?php if ($files): ?>
                <ul class="ticket-request-files" aria-label="Archivos adjuntos">
                    <?php
                    $request_attachment_count = count($files);
                    foreach ($files as $request_attachment_index => $file) {
                        include __DIR__ . '/layouts/ticket_attachment.php';
                    }
                    unset($request_attachment_count, $request_attachment_index);
                    ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>

    <section class="ticket-conversation" id="ticket-conversation" aria-labelledby="ticket-conversation-title">
        <header class="ticket-conversation-heading">
            <i class="fa-regular fa-comments" aria-hidden="true"></i>
            <div>
                <h2 id="ticket-conversation-title">Conversación de la solicitud</h2>
                <p class="module-note"><?= count($replies) ?> <?= count($replies) === 1 ? 'mensaje' : 'mensajes' ?></p>
            </div>
            <?php if ($can_update_ticket): ?>
                <a class="ticket-compose-link" href="#reply-message"><i class="fa-solid fa-reply" aria-hidden="true"></i> Responder</a>
            <?php endif; ?>
        </header>

        <?php if (isset($reply_feedback[$ticket_feedback])): ?>
            <p class="ticket-conversation-feedback<?= $ticket_feedback === 'email_unconfirmed' ? ' is-warning' : '' ?>" role="status">
                <?= $reply_feedback[$ticket_feedback] ?>
                <?php if ($ticket_feedback === 'email_unconfirmed' && ($_SESSION['admin_role'] ?? '') === 'superadmin'): ?>
                    <a href="resend_settings.php">Revisar Resend</a>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if (!$replies): ?>
            <div class="ticket-conversation-empty">
                <i class="fa-regular fa-message" aria-hidden="true"></i>
                <p>Aún no hay respuestas ni notas internas.</p>
            </div>
        <?php else: ?>
            <ol class="ticket-thread" aria-label="Historial de respuestas">
                <?php foreach ($replies as $reply): ?>
                    <?php
                    $private = (bool)$reply['is_internal'];
                    $agent = $reply['user_id'] !== null;
                    $author = $agent ? ($reply['user_name'] ?? 'Agente') : $ticket['client_name'];
                    if ($private && !$agent) {
                        $author = 'Equipo de soporte';
                    }
                    $kind = $private ? 'Nota interna' : ($agent ? 'Respuesta al cliente' : 'Mensaje del cliente');
                    $icon = $private ? 'fa-lock' : ($agent ? 'fa-headset' : 'fa-user');
                    $reply_time = strtotime($reply['created_at']);
                    $email_status = $agent && !$private ? ($reply['email_status'] ?? null) : null;
                    $delivery_label = match ($email_status) {
                        'accepted' => 'Envío aceptado',
                        'pending', 'unconfirmed' => 'Correo sin confirmar',
                        default => '',
                    };
                    ?>
                    <li class="ticket-thread-entry<?= $private ? ' is-private' : '' ?>">
                        <span class="ticket-thread-icon" aria-hidden="true"><i class="fa-solid <?= $icon ?>"></i></span>
                        <article class="ticket-thread-message">
                            <header class="ticket-thread-meta">
                                <strong><?= $escape_detail($author) ?></strong>
                                <span class="ticket-thread-kind"><?= $kind ?></span>
                                <?php if ($delivery_label !== ''): ?>
                                    <span class="ticket-thread-delivery<?= $email_status === 'accepted' ? ' is-accepted' : '' ?>">
                                        <i class="fa-solid <?= $email_status === 'accepted' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i> <?= $delivery_label ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($reply_time !== false): ?>
                                    <time datetime="<?= date(DATE_ATOM, $reply_time) ?>"><?= date('d/m/Y, H:i', $reply_time) ?></time>
                                <?php endif; ?>
                            </header>
                            <p><?= $escape_detail($reply['message']) ?></p>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php if ($can_update_ticket): ?>
            <form method="post" class="ticket-composer">
                <?= csrf_input() ?>
                <fieldset class="ticket-composer-modes">
                    <legend>Tipo de mensaje</legend>
                    <label>
                        <input type="radio" name="reply_visibility" value="public" checked>
                        <i class="fa-solid fa-reply" aria-hidden="true"></i> Responder al cliente
                    </label>
                    <label>
                        <input type="radio" name="reply_visibility" value="internal">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i> Nota interna
                    </label>
                </fieldset>
                <div class="ticket-composer-context">
                    <p class="ticket-composer-recipient"><i class="fa-regular fa-envelope" aria-hidden="true"></i> Para <strong><?= $escape_detail($ticket['client_email'] ?: 'Sin correo registrado') ?></strong></p>
                    <p class="ticket-composer-private"><i class="fa-solid fa-lock" aria-hidden="true"></i> Visible solo para el equipo de soporte.</p>
                </div>
                <label for="reply-message" class="ticket-composer-label">Mensaje</label>
                <textarea id="reply-message" name="message" class="form-control" maxlength="10000" rows="4" placeholder="Escribe un mensaje…" required></textarea>
                <div class="ticket-composer-actions">
                    <button type="submit" name="send_reply" class="btn btn-primary">
                        <span class="ticket-composer-recipient"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Enviar respuesta</span>
                        <span class="ticket-composer-private"><i class="fa-solid fa-lock" aria-hidden="true"></i> Guardar nota interna</span>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </section>

<script data-admin-page-script>
(() => {
    const button = document.querySelector('[data-ticket-copy]');
    const reference = document.getElementById('ticket-reference');
    const status = document.getElementById('ticket-copy-status');
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(reference.textContent.trim());
            status.textContent = 'Radicado copiado';
        } catch {
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(reference);
            selection.removeAllRanges();
            selection.addRange(range);
            status.textContent = 'Radicado seleccionado';
        }
    });
})();

</script>
<?php include 'layouts/footer.php'; ?>
