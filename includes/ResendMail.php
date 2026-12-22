<?php

final class ResendMail
{
    public static function settings(): ?array
    {
        $settings = self::readSettings('resend.json');
        if ($settings !== null && !isset($settings['api_key'], $settings['from_email'], $settings['from_name'])) {
            throw new RuntimeException('La configuración de correo está incompleta.');
        }
        return $settings;
    }

    public static function save(string $apiKey, string $fromEmail, string $fromName, string $replyTo): void
    {
        self::ensurePrivateDirectory();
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
            self::writeSettings('resend.json', ['api_key' => $apiKey, 'from_email' => $fromEmail, 'from_name' => $fromName, 'reply_to' => $replyTo]);
        } finally {
            fclose($lock);
        }
    }

    public static function pqrRecipients(): array
    {
        $settings = self::readSettings('pqr-recipients.json') ?? ['to' => '', 'cc' => ''];
        if (!is_string($settings['to'] ?? null) || !is_string($settings['cc'] ?? null)) {
            throw new RuntimeException('La configuración de destinatarios es inválida.');
        }
        return $settings;
    }

    public static function savePqrRecipients(string $to, string $cc): void
    {
        if ($to === '' && $cc !== '') {
            throw new DomainException('Ingresa el correo principal para agregar una copia.');
        }
        foreach ([$to, $cc] as $address) {
            if ($address !== '' && (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL))) {
                throw new DomainException('Revisa que los correos sean válidos.');
            }
        }
        if ($to !== '' && strcasecmp($to, $cc) === 0) {
            throw new DomainException('Usa un correo diferente para la copia.');
        }

        self::ensurePrivateDirectory();
        self::writeSettings('pqr-recipients.json', ['to' => $to, 'cc' => $cc]);
    }

    private static function ensurePrivateDirectory(): void
    {
        if (!is_dir(PRIVATE_MAIL_DIR) && !mkdir(PRIVATE_MAIL_DIR, 0700, true) && !is_dir(PRIVATE_MAIL_DIR)) {
            throw new RuntimeException('No se pudo crear el directorio privado de correo.');
        }
    }

    private static function readSettings(string $name): ?array
    {
        $file = PRIVATE_MAIL_DIR . '/' . $name;
        if (!is_file($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('No se pudo leer la configuración de correo.');
        }
        $settings = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($settings)) {
            throw new RuntimeException('La configuración de correo es inválida.');
        }
        return $settings;
    }

    private static function writeSettings(string $name, array $settings): void
    {
        // Replace the file atomically so readers never see interrupted writes.
        $contents = json_encode($settings, JSON_THROW_ON_ERROR);
        $temporary = tempnam(PRIVATE_MAIL_DIR, 'mail-');
        if ($temporary === false) {
            throw new RuntimeException('No se pudo crear el archivo privado de correo.');
        }
        try {
            if (!chmod($temporary, 0600) || file_put_contents($temporary, $contents) !== strlen($contents)
                || !rename($temporary, PRIVATE_MAIL_DIR . '/' . $name)) {
                throw new RuntimeException('No se pudo guardar la configuración de correo.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public static function send(array $settings, string $to, string $subject, string $html, string $text, string $cc = ''): string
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
        if ($cc !== '') {
            $payload['cc'] = [$cc];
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
