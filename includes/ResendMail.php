<?php

final class ResendMail
{
    public static function settings(): ?array
    {
        $file = PRIVATE_MAIL_DIR . '/resend.json';
        if (!is_file($file)) {
            return null;
        }

        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('No se pudo leer la configuración de correo.');
        }
        $settings = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (!isset($settings['api_key'], $settings['from_email'], $settings['from_name'])) {
            throw new RuntimeException('La configuración de correo está incompleta.');
        }
        return $settings;
    }

    public static function save(string $apiKey, string $fromEmail, string $fromName, string $replyTo): void
    {
        if (!is_dir(PRIVATE_MAIL_DIR) && !mkdir(PRIVATE_MAIL_DIR, 0700, true) && !is_dir(PRIVATE_MAIL_DIR)) {
            throw new RuntimeException('No se pudo crear el directorio privado de correo.');
        }

        $lock = fopen(PRIVATE_MAIL_DIR . '/resend.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('No se pudo guardar la configuración de correo.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear la configuración de correo.');
            }
            $apiKey = $apiKey !== '' ? $apiKey : (self::settings()['api_key'] ?? '');
            if (!preg_match('/\Are_[a-zA-Z0-9_-]{8,252}\z/', $apiKey)) {
                throw new DomainException('Ingresa una clave API válida de Resend.');
            }
            $settings = ['api_key' => $apiKey, 'from_email' => $fromEmail, 'from_name' => $fromName, 'reply_to' => $replyTo];
            $contents = json_encode($settings, JSON_THROW_ON_ERROR);
            $temporary = tempnam(PRIVATE_MAIL_DIR, 'resend-');
            if ($temporary === false) {
                throw new RuntimeException('No se pudo crear el archivo privado de correo.');
            }
            try {
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $contents) !== strlen($contents)
                    || !rename($temporary, PRIVATE_MAIL_DIR . '/resend.json')) {
                    throw new RuntimeException('No se pudo guardar la configuración de correo.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    public static function send(array $settings, string $to, string $subject, string $html, string $text): string
    {
        $payload = [
            'from' => $settings['from_name'] . ' <' . $settings['from_email'] . '>',
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
        if (!empty($settings['reply_to'])) {
            $payload['reply_to'] = $settings['reply_to'];
        }

        $request = curl_init('https://api.resend.com/emails');
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['api_key'], 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
        ]);
        $response = curl_exec($request);
        $status = (int)curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        if ($response === false) {
            throw new DomainException('No se pudo confirmar la conexión con Resend.');
        }
        $result = json_decode($response, true);
        if ($status >= 200 && $status < 300 && is_string($result['id'] ?? null) && $result['id'] !== '') {
            return $result['id'];
        }
        throw new DomainException(match ($status) {
            401 => 'Resend rechazó la clave API.',
            403 => 'Resend rechazó el envío. Comprueba el dominio del remitente y los permisos de la clave.',
            422 => 'Resend rechazó los datos del correo. Comprueba el remitente.',
            429 => 'Resend limitó los envíos. Inténtalo en unos minutos.',
            default => 'Resend no confirmó el envío.',
        });
    }
}
