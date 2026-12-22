<?php
if (!isset($is_preview) || !$is_preview) {
    http_response_code(404);
    exit;
}

$escape = static fn(?string $value): string => htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$display_date = static fn(?string $value): string => $value ? date('d/m/Y H:i', strtotime($value)) : '';
$status_class = ['Abierto' => 'bg-open', 'En Proceso' => 'bg-process', 'Resuelto' => 'bg-resolved'][$ticket['status']] ?? 'bg-danger';
$details = [
    'Nombre' => $ticket['client_name'],
    'Documento' => $ticket['client_document'],
    'Correo' => $ticket['client_email'],
    'Teléfono' => $ticket['client_phone'],
    'Departamento' => $ticket['department'],
    'Ciudad' => $ticket['ciudad'],
    'Dirección' => $ticket['address'],
    'Fecha de radicación' => $display_date($ticket['created_at']),
    'Última actualización' => $display_date($ticket['updated_at']),
];
?>
<header class="ticket-preview-heading">
    <div class="ticket-preview-meta">
        <span class="radicado-code-pill"><?= $escape($ticket['radicado']) ?></span>
        <span class="status-badge <?= $status_class ?>"><?= $escape($ticket['status']) ?></span>
        <span class="type-badge-pill"><?= $escape($ticket['type']) ?></span>
    </div>
    <h3><?= $escape($ticket['subject']) ?></h3>
</header>
<section class="ticket-preview-section" aria-labelledby="ticket-description-title">
    <h4 id="ticket-description-title">Descripción</h4>
    <p class="ticket-preview-text"><?= $escape($ticket['description']) ?></p>
</section>
<section class="ticket-preview-section" aria-labelledby="ticket-contact-title">
    <h4 id="ticket-contact-title">Cliente y radicación</h4>
    <dl class="ticket-preview-details">
        <?php foreach ($details as $label => $value): ?>
            <div><dt><?= $label ?></dt><dd><?= $escape(trim($value ?? '') !== '' ? $value : 'Sin registrar') ?></dd></div>
        <?php endforeach; ?>
    </dl>
</section>
<section class="ticket-preview-section" aria-labelledby="ticket-attachment-title">
    <h4 id="ticket-attachment-title">Adjuntos de la solicitud (<?= count($files) ?>)</h4>
    <?php if (!$files): ?><p class="module-note">Sin archivos adjuntos.</p><?php endif; ?>
    <?php if ($files): ?>
        <ul class="ticket-preview-files">
            <?php foreach ($files as $file) include __DIR__ . '/ticket_attachment.php'; ?>
        </ul>
    <?php endif; ?>
</section>
<section class="ticket-preview-section" aria-labelledby="ticket-history-title">
    <h4 id="ticket-history-title">Historial (<?= count($replies) ?>)</h4>
    <?php if (!$replies): ?><p class="module-note">Aún no hay respuestas ni notas internas.</p><?php endif; ?>
    <?php if ($replies): ?>
        <ol class="ticket-preview-history">
            <?php foreach ($replies as $reply): ?>
                <li class="bubble<?= $reply['is_internal'] ? ' internal' : ($reply['user_id'] ? ' agent' : ' client') ?>">
                    <div class="bubble-meta">
                        <strong><?= $escape($reply['user_id'] ? ($reply['user_name'] ?? 'Agente') : $ticket['client_name']) ?></strong>
                        <span><?= $display_date($reply['created_at']) ?></span>
                    </div>
                    <?php if ($reply['is_internal']): ?><p class="ticket-preview-note">Nota interna</p><?php endif; ?>
                    <p class="ticket-preview-text"><?= $escape($reply['message']) ?></p>
                    <?php if (!empty($reply_files[$reply['id']])): ?>
                        <ul class="ticket-preview-files">
                            <?php
                            $is_reply_attachment = true;
                            foreach ($reply_files[$reply['id']] as $file) include __DIR__ . '/ticket_attachment.php';
                            unset($is_reply_attachment);
                            ?>
                        </ul>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</section>
