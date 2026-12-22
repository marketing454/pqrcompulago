<?php
if (!isset($file) || !is_array($file)) {
    http_response_code(404);
    exit;
}
$attachment_name = htmlspecialchars($file['file_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$attachment_extension = strtolower(pathinfo($file['file_name'], PATHINFO_EXTENSION));
$attachment_url = 'download_file.php?id=' . (int)$file['id'] . (!empty($is_reply_attachment) ? '&amp;source=reply' : '');
$can_preview_image = in_array($attachment_extension, ['jpg', 'jpeg', 'png'], true);
?>
<li class="ticket-attachment">
    <?php if (isset($request_attachment_count)): ?>
        <div class="ticket-request-file">
            <span class="ticket-request-file-icon" aria-hidden="true">
                <i class="fa-regular <?= $can_preview_image ? 'fa-file-image' : ($attachment_extension === 'pdf' ? 'fa-file-pdf' : 'fa-file') ?>"></i>
            </span>
            <div>
                <span class="ticket-attachment-name"><?= $attachment_name ?></span>
                <?php if ($request_attachment_index === 0): ?>
                    <span class="ticket-request-file-count"><?= $request_attachment_count ?> <?= $request_attachment_count === 1 ? 'archivo adjunto' : 'archivos adjuntos' ?></span>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <span class="ticket-attachment-name"><?= $attachment_name ?></span>
    <?php endif; ?>
    <div class="ticket-attachment-actions">
        <?php if ($can_preview_image): ?>
            <a class="file-chip" href="<?= $attachment_url ?>&amp;preview=1" data-image-preview target="_blank" rel="noopener noreferrer">
                <i class="fa-regular fa-eye" aria-hidden="true"></i> <span>Vista previa</span>
            </a>
        <?php elseif ($attachment_extension === 'pdf'): ?>
            <a class="file-chip" href="<?= $attachment_url ?>&amp;preview=1" target="_blank" rel="noopener noreferrer">
                <i class="fa-regular fa-eye" aria-hidden="true"></i> Ver PDF <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
            </a>
        <?php endif; ?>
        <a class="file-chip" href="<?= $attachment_url ?>" download aria-label="Descargar <?= $attachment_name ?>">
            <i class="fa-solid fa-download" aria-hidden="true"></i> Descargar
        </a>
    </div>
</li>
