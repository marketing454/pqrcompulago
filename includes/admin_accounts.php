<?php

function account_text(array $values, string $key): string
{
    return is_string($values[$key] ?? null) ? $values[$key] : '';
}

function account_password_is_valid(string $password): bool
{
    return strlen($password) <= 72 && mb_strlen($password, 'UTF-8') >= 12 && !str_contains($password, "\0");
}

function account_link_digest(string $token): ?string
{
    return preg_match('/\A[a-f0-9]{64}\z/', $token) ? hash('sha256', $token) : null;
}

function create_account_link(PDO $pdo, string $email, string $purpose, ?string $role, ?array $account): string
{
    $base = parse_url(SITE_URL);
    if (!$base || empty($base['host']) || isset($base['user']) || isset($base['pass']) || isset($base['query']) || isset($base['fragment'])
        || !in_array($base['scheme'] ?? '', IS_PRODUCTION ? ['https'] : ['https', 'http'], true)) {
        throw new RuntimeException('Invalid account link base URL.');
    }

    $token = bin2hex(random_bytes(32));
    $marker = hash('sha256', $token);
    $credential = $account ? hash('sha256', $account['password']) : null;
    $duration = $purpose === 'reset' ? 30 : 1440;
    $page = $purpose === 'reset' ? 'reset_password.php' : 'register.php';
    $insert = $pdo->prepare('INSERT INTO admin_account_links (token_hash, purpose, email, role, user_id, credential_hash, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))');
    $insert->execute([$marker, $purpose, $email, $role, $account['id'] ?? null, $credential, $duration]);

    return SITE_URL . '/admin/' . $page . '#token=' . $token;
}

function consume_account_link(PDO $pdo, string $token, string $purpose, string $password, string $name = ''): bool
{
    $digest = account_link_digest($token);
    if ($digest === null) {
        return false;
    }

    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $select = $pdo->prepare('SELECT * FROM admin_account_links WHERE token_hash = ? AND purpose = ? AND expires_at > NOW() FOR UPDATE');
        $select->execute([$digest, $purpose]);
        $link = $select->fetch();
        if (!$link) {
            $pdo->rollBack();
            return false;
        }

        if ($purpose === 'invite') {
            $activate = $pdo->prepare('INSERT INTO users_admin (name, email, password, role) VALUES (?, ?, ?, ?)');
            $activate->execute([$name, $link['email'], $password_hash, $link['role']]);
        } else {
            $select_user = $pdo->prepare('SELECT email, password FROM users_admin WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $select_user->execute([$link['user_id']]);
            $account = $select_user->fetch();
            if (!$account || $link['email'] !== $account['email'] || !hash_equals($link['credential_hash'], hash('sha256', $account['password']))) {
                $pdo->rollBack();
                return false;
            }
            if (password_verify($password, $account['password'])) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare('UPDATE users_admin SET password = ? WHERE id = ?');
            $update->execute([$password_hash, $link['user_id']]);
        }

        $delete = $pdo->prepare('DELETE FROM admin_account_links WHERE token_hash = ?');
        $delete->execute([$digest]);
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        if ($exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1062) {
            return false;
        }
        throw $exception;
    }
}
