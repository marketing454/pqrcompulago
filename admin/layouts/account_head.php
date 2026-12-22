<?php
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title><?= $escape($account_title) ?> | Compulago</title>
    <link rel="stylesheet" href="../public/css/style.css">
    <link rel="stylesheet" href="../public/css/login.css">
    <link rel="stylesheet" href="../public/css/pixel-select.css">
    <script src="../public/js/pixel-select.js" defer></script>
    <script src="../public/js/account-link.js" defer></script>
</head>
<body class="admin-login">
    <main class="login-shell">
        <header class="login-brand">
            <img src="../public/images/compulago-logo.svg" width="589" height="127" alt="Compulago">
            <span>Gestión de PQR</span>
        </header>
        <section class="login-sheet" aria-labelledby="login-title">
            <header class="login-intro">
                <h1 id="login-title"><?= $escape($account_title) ?></h1>
                <p><?= $escape($account_description) ?></p>
            </header>
            <?php if (!empty($error)): ?><p class="login-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>
            <?php if (!empty($notice)): ?><p class="login-notice" role="status"><?= $escape($notice) ?></p><?php endif; ?>
