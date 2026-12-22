<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_once __DIR__ . '/../includes/Mailer.php';

function take_recovery_requests(PDO $pdo): array
{
    $pdo->beginTransaction();
    try {
        $jobs = $pdo->query('SELECT id, email FROM admin_recovery_queue
            WHERE requested_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
            ORDER BY id LIMIT 10 FOR UPDATE SKIP LOCKED')->fetchAll();
        $delete = $pdo->prepare('DELETE FROM admin_recovery_queue WHERE id = ?');
        foreach ($jobs as $job) {
            $delete->execute([$job['id']]);
        }
        $pdo->commit();
        return $jobs;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

$find_account = $pdo->prepare('SELECT id, email, password FROM users_admin WHERE email = ? AND deleted_at IS NULL');
$discard_link = $pdo->prepare("DELETE FROM admin_account_links WHERE token_hash = ? AND purpose = 'reset'");
$run_once = in_array('--once', $argv, true);
for ($iteration = 0; ; $iteration++) {
    try {
        if ($iteration % 60 === 0) {
            $pdo->exec('DELETE FROM admin_recovery_queue WHERE requested_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
            $pdo->exec('DELETE FROM admin_account_links WHERE expires_at <= NOW()');
        }
        foreach (take_recovery_requests($pdo) as $job) {
            if (!Mailer::configured()) {
                continue;
            }
            $find_account->execute([$job['email']]);
            $account = $find_account->fetch();
            if (!$account) {
                continue;
            }
            $url = create_account_link($pdo, $account['email'], 'reset', null, $account);
            if (!Mailer::sendPasswordRecovery($account['email'], $url)) {
                $discard_link->execute([account_link_digest(substr($url, -64))]);
            }
        }
    } catch (Throwable $exception) {
        error_log('Admin recovery delivery unavailable: ' . get_class($exception));
        exit(1);
    }
    if ($run_once) {
        break;
    }
    sleep(5);
}
