<?php
/**
 * Pengirim email SMTP sederhana (tanpa library tambahan).
 * Mendukung Gmail: ssl://smtp.gmail.com:465 atau STARTTLS di port 587, AUTH LOGIN.
 */

function mailConfig(): array {
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/mail_config.php';
        $config = is_file($file) ? (array)(require $file) : [];
    }
    return $config;
}

function isMailConfigured(?array $config = null): bool {
    $config = $config ?? mailConfig();
    return trim((string)($config['username'] ?? '')) !== '' && trim((string)($config['password'] ?? '')) !== '';
}

function smtpCleanHeader(string $value): string {
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function smtpRead($fp): array {
    $reply = '';
    $code = 0;
    while (($line = fgets($fp, 1024)) !== false) {
        $reply .= $line;
        $code = (int)substr($line, 0, 3);
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    return [$code, trim($reply)];
}

function smtpCommand($fp, string $command, array $okCodes): string {
    fwrite($fp, $command . "\r\n");
    [$code, $reply] = smtpRead($fp);
    if (!in_array($code, $okCodes, true)) {
        throw new RuntimeException('SMTP menolak perintah (' . $code . '): ' . $reply);
    }
    return $reply;
}

/**
 * @return array{0: bool, 1: string} [berhasil, pesan galat]
 */
function sendMail(string $to, string $subject, string $textBody, string $htmlBody = '', ?array $config = null): array {
    $config = $config ?? mailConfig();
    if (!isMailConfigured($config)) {
        return [false, 'SMTP belum dikonfigurasi'];
    }

    $to = smtpCleanHeader($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Alamat email tujuan tidak valid'];
    }

    $username  = smtpCleanHeader((string)$config['username']);
    $password  = str_replace(' ', '', (string)$config['password']);
    $fromEmail = smtpCleanHeader((string)(($config['from_email'] ?? '') ?: $username));
    $fromName  = smtpCleanHeader((string)($config['from_name'] ?? 'ArenaHub'));
    $host      = (string)$config['host'];
    $port      = (int)$config['port'];
    $secure    = (string)($config['secure'] ?? 'ssl');
    $timeout   = (int)($config['timeout'] ?? 15);

    $boundary = 'ah_' . bin2hex(random_bytes(8));
    $headers = [
        'Date: ' . date('r'),
        'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode(smtpCleanHeader($subject)) . '?=',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@arenahub.local>',
        'MIME-Version: 1.0',
    ];

    if ($htmlBody !== '') {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($textBody))
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody))
            . '--' . $boundary . "--\r\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($textBody));
    }
    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // Dot-stuffing sesuai RFC 5321
    $message = preg_replace('/^\./m', '..', $message) ?? $message;

    $fp = null;
    try {
        $scheme = $secure === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($scheme . $host . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$fp) {
            throw new RuntimeException('Tidak bisa terhubung ke ' . $host . ':' . $port . ' (' . $errstr . ')');
        }
        stream_set_timeout($fp, $timeout);

        [$code, $reply] = smtpRead($fp);
        if ($code !== 220) {
            throw new RuntimeException('Sapaan server tidak valid: ' . $reply);
        }

        $ehloName = 'localhost';
        smtpCommand($fp, 'EHLO ' . $ehloName, [250]);

        if ($secure === 'tls') {
            smtpCommand($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Gagal mengaktifkan enkripsi TLS');
            }
            smtpCommand($fp, 'EHLO ' . $ehloName, [250]);
        }

        smtpCommand($fp, 'AUTH LOGIN', [334]);
        smtpCommand($fp, base64_encode($username), [334]);
        smtpCommand($fp, base64_encode($password), [235]);
        smtpCommand($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        smtpCommand($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtpCommand($fp, 'DATA', [354]);
        fwrite($fp, $message . "\r\n.\r\n");
        [$code, $reply] = smtpRead($fp);
        if ($code !== 250) {
            throw new RuntimeException('Pesan ditolak (' . $code . '): ' . $reply);
        }
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, ''];
    } catch (Throwable $e) {
        if (is_resource($fp)) {
            @fclose($fp);
        }
        return [false, $e->getMessage()];
    }
}