<?php
/**
 * Sending email over SMTP. Settings are the SMTP_* and MAIL_FROM_* values in config.php.
 */

/**
 * Send an HTML email with a plain-text version and optional attachments.
 * $attachments is [['name' => 'file.pdf', 'type' => 'application/pdf', 'data' => bytes], ...].
 * Returns false, and writes the reason to the PHP error log, when the email could not be sent.
 */
function send_app_email(string $to, string $subject, string $html, string $text = '', array $attachments = []): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    if (SMTP_HOST === '' || !filter_var(MAIL_FROM_ADDRESS, FILTER_VALIDATE_EMAIL)) {
        error_log('App email not sent: SMTP host or sender address is missing.');
        return false;
    }
    // A local test inbox such as Mailpit needs no login. Real providers need both values.
    if ((SMTP_USERNAME === '') !== (SMTP_PASSWORD === '')) {
        error_log('App email not sent: SMTP username and password must both be provided.');
        return false;
    }
    $socket = null;
    try {
        $socket = smtp_connect();
        smtp_command($socket, 'MAIL FROM:<' . MAIL_FROM_ADDRESS . '>', [250]);
        smtp_command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_command($socket, 'DATA', [354]);
        smtp_command($socket, email_message($to, $subject, $html, $text, $attachments) . "\r\n.", [250]);
        fwrite($socket, "QUIT\r\n");
        return true;
    } catch (Throwable $ex) {
        error_log('App email not sent: ' . $ex->getMessage());
        return false;
    } finally {
        if (is_resource($socket)) fclose($socket);
    }
}

/** Open the connection, turn on encryption and sign in. */
function smtp_connect()
{
    $secure = strtolower(SMTP_ENCRYPTION);
    if (!in_array($secure, ['tls', 'ssl', 'none'], true)) throw new RuntimeException('SMTP_ENCRYPTION must be tls, ssl or none.');
    $socket = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : '') . SMTP_HOST . ':' . (int) SMTP_PORT, $errno, $errstr, 20);
    if (!$socket) throw new RuntimeException("SMTP connection failed: $errstr ($errno)");
    stream_set_timeout($socket, 20);
    smtp_expect($socket, [220]);
    smtp_command($socket, 'EHLO localhost', [250]);
    if ($secure === 'tls') {
        smtp_command($socket, 'STARTTLS', [220]);
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP encryption could not be started.');
        smtp_command($socket, 'EHLO localhost', [250]);
    }
    if (SMTP_USERNAME !== '') {
        smtp_command($socket, 'AUTH LOGIN', [334]);
        smtp_command($socket, base64_encode(SMTP_USERNAME), [334]);
        smtp_command($socket, base64_encode(SMTP_PASSWORD), [235]);
    }
    return $socket;
}

/** Send one line (or the whole message after DATA) and check the reply code. */
function smtp_command($socket, string $line, array $expected): void
{
    for ($data = $line . "\r\n"; $data !== ''; $data = substr($data, $sent)) {
        $sent = fwrite($socket, $data);
        if (!$sent) throw new RuntimeException('SMTP connection was lost while sending.');
    }
    smtp_expect($socket, $expected);
}

/** Read the server's reply. Replies can span lines; the last one has a space after the code. */
function smtp_expect($socket, array $expected): void
{
    $reply = '';
    while (($line = fgets($socket, 515)) !== false) {
        $reply .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    if (!in_array((int) substr($reply, 0, 3), $expected, true)) throw new RuntimeException('SMTP server replied: ' . trim($reply));
}

/** Build the message: text and HTML versions first, then the attachments. Everything is base64, so any language is safe. */
function email_message(string $to, string $subject, string $html, string $text, array $attachments): string
{
    if ($text === '') $text = trim(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", $html)));
    $word = fn($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
    $part = fn($headers, $data) => $headers . "\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($data));
    $multipart = function (string $kind, array $parts): string {
        $boundary = $kind . '_' . bin2hex(random_bytes(12));
        return "Content-Type: multipart/$kind; boundary=\"$boundary\"\r\n\r\n--$boundary\r\n" . implode("--$boundary\r\n", $parts) . "--$boundary--\r\n";
    };
    $body = $multipart('alternative', [
        $part('Content-Type: text/plain; charset=UTF-8', $text),
        $part('Content-Type: text/html; charset=UTF-8', $html),
    ]);
    if ($attachments) {
        $parts = [$body];
        foreach ($attachments as $a) $parts[] = $part("Content-Type: {$a['type']}; name=\"{$a['name']}\"\r\nContent-Disposition: attachment; filename=\"{$a['name']}\"", $a['data']);
        $body = $multipart('mixed', $parts);
    }
    return implode("\r\n", [
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . substr(strrchr(MAIL_FROM_ADDRESS, '@'), 1) . '>',
        'From: ' . $word(MAIL_FROM_NAME) . ' <' . MAIL_FROM_ADDRESS . '>',
        'To: <' . $to . '>',
        'Subject: ' . $word($subject),
        'MIME-Version: 1.0',
    ]) . "\r\n" . $body;
}

/** The app's email design: a heading, a message and an optional details box. */
function app_email_template(string $heading, string $message, string $details = ''): string
{
    $safeHeading = e($heading);
    $safeMessage = nl2br(e($message));
    $safeDetails = $details !== '' ? '<div style="margin-top:22px;padding:16px;background:#f1f5f9;border-radius:10px;color:#475569;font-size:13px;line-height:1.6">' . nl2br(e($details)) . '</div>' : '';
    return '<!doctype html><html><body style="margin:0;padding:32px 12px;background:#f1f5f9;font-family:Arial,sans-serif;color:#172033"><div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden"><div style="padding:24px 30px;background:#123b35;color:#fff"><div style="font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#a7f3d0">' . e(SITE_NAME) . '</div><h1 style="font-size:23px;margin:12px 0 0">' . $safeHeading . '</h1></div><div style="padding:30px;font-size:15px;line-height:1.7"><p style="margin-top:0">Hello,</p><p>' . $safeMessage . '</p>' . $safeDetails . '<p style="margin:26px 0 0;color:#64748b;font-size:12px">This is an automated email. Please do not reply.</p></div></div></body></html>';
}
