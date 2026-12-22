<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title ?? 'Gestión PQR', ENT_QUOTES, 'UTF-8'); ?> | Compulago</title>
    <!-- Google Fonts: Plus Jakarta Sans & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../public/css/loading.css">
    <script src="../public/js/loading.js?v=2" defer></script>
    <script src="../public/js/admin-navigation.js?v=<?= filemtime(__DIR__ . '/../../public/js/admin-navigation.js') ?>" defer></script>
    <script src="../public/js/ticket-preview.js" defer></script>
    <script src="../public/js/ticket-attachments.js" defer></script>
    <link rel="stylesheet" href="../public/css/admin.css?v=<?= filemtime(__DIR__ . '/../../public/css/admin.css') ?>">
    <link rel="stylesheet" href="../public/css/pixel-select.css">
    <script src="../public/js/pixel-select.js" defer></script>
</head>
<body class="pqr-admin">
