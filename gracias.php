<?php
$radicado = $_GET['radicado'] ?? '';
if (!is_string($radicado) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{7,29}\z/', $radicado)) {
    header('Location: index.php');
    exit;
}

$notification_failed = ($_GET['notification'] ?? '') === 'failed';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="same-origin">
    <title>Solicitud radicada | Compulago</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/css/style.css">
    <link rel="stylesheet" href="public/css/receipt.css">
    <script src="public/js/receipt.js" defer></script>
</head>
<body class="pqr-receipt">
    <main class="receipt-shell">
        <header class="receipt-header">
            <img src="public/images/compulago-logo.svg" width="589" height="127" alt="Compulago">
            <span>Atención al cliente</span>
        </header>

        <article class="receipt-sheet" aria-labelledby="receipt-title">
            <div class="receipt-intro">
                <svg class="receipt-mark" viewBox="0 0 48 48" aria-hidden="true">
                    <circle cx="24" cy="24" r="22" />
                    <path d="m15 24 6 6 12-12" pathLength="1" />
                </svg>
                <div>
                    <h1 id="receipt-title">Solicitud radicada</h1>
                    <p>Guarda este número para consultar el estado de tu solicitud.</p>
                </div>
            </div>

            <div class="receipt-reference">
                <div>
                    <p>Número de radicado</p>
                    <code id="radicadoCode"><?= htmlspecialchars($radicado, ENT_QUOTES, 'UTF-8') ?></code>
                </div>
                <button type="button" class="receipt-button receipt-copy" id="copyBtn" aria-describedby="copyStatus" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="8" y="8" width="12" height="12" rx="2" />
                        <path d="M16 5a1 1 0 0 0-1-1H6a2 2 0 0 0-2 2v9a1 1 0 0 0 1 1" />
                    </svg>
                    <span>Copiar</span>
                </button>
            </div>
            <p class="receipt-visually-hidden" id="copyStatus" role="status"></p>

            <nav class="receipt-actions" aria-label="Acciones de tu solicitud">
                <a class="receipt-button receipt-primary" href="index.php?modo=consultar&amp;radicado=<?= rawurlencode($radicado) ?>">
                    Consultar PQR
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                </a>
                <a class="receipt-button" href="index.php">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg>
                    Volver al formulario
                </a>
            </nav>

            <section class="receipt-next" aria-labelledby="receipt-next-title">
                <h2 id="receipt-next-title">Qué sigue</h2>
                <ol class="receipt-steps">
                    <li aria-current="step">
                        <span class="receipt-step-done" aria-hidden="true"></span>
                        Radicación
                    </li>
                    <li><span aria-hidden="true">2</span> Asignación</li>
                    <li><span aria-hidden="true">3</span> Respuesta</li>
                </ol>
            </section>

            <?php if ($notification_failed): ?>
                <p class="receipt-notice receipt-notice-warning">El correo de confirmación no se pudo enviar. Puedes hacer seguimiento con tu radicado y el correo o documento que registraste.</p>
            <?php else: ?>
                <p class="receipt-notice">Te enviamos un correo con los detalles de tu solicitud.</p>
            <?php endif; ?>
        </article>
    </main>
</body>
</html>
