<?php
declare(strict_types=1);

// Email through PHPMailer 6 + Gmail SMTP (same setup as the lharaws project).
// Settings come from environment variables MAIL_USERNAME, MAIL_PASSWORD, MAIL_HOST, MAIL_PORT, MAIL_FROM_NAME (Vercel),
// or else from config/mail.php (XAMPP). Without either, emails go to storage/mail-outbox.log instead (demo mode).
require_once __DIR__ . '/email_templates.php';

function mail_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/../config/mail.php';
        $config = getenv('MAIL_USERNAME')
            ? [
                'host' => getenv('MAIL_HOST') ?: 'smtp.gmail.com',
                'port' => (int) (getenv('MAIL_PORT') ?: 587),
                'username' => (string) getenv('MAIL_USERNAME'),
                'password' => (string) getenv('MAIL_PASSWORD'),
                'from_name' => getenv('MAIL_FROM_NAME') ?: 'Lagalag Mountain Resort',
            ]
            : (is_file($file) ? (array) require $file : []);
    }
    return $config;
}

function mail_is_configured(): bool
{
    if (defined('MAIL_OUTBOX')) {
        return false; // tests define MAIL_OUTBOX so they never send real email
    }
    $c = mail_config();
    return ($c['username'] ?? '') !== '' && ($c['password'] ?? '') !== '';
}

function mail_outbox_path(): string
{
    return defined('MAIL_OUTBOX') ? MAIL_OUTBOX : __DIR__ . '/../storage/mail-outbox.log';
}

function send_mail(string $to, string $name, string $subject, string $html, string $text): bool
{
    $to = sanitize_mail_header($to);
    $name = sanitize_mail_header($name);
    $subject = sanitize_mail_header($subject);
    if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        error_log('Lagalag mail skipped: invalid recipient email.');
        return false;
    }

    if (!mail_is_configured()) {
        $path = mail_outbox_path();
        if ($path === '' || is_dir($path)) {
            error_log('Lagalag demo mail failed: outbox path is not writable.');
            return false;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('Lagalag demo mail failed: could not prepare outbox directory.');
            return false;
        }
        $entry = '[' . date('Y-m-d H:i:s') . "] To: {$name} <{$to}>\nSubject: {$subject}\n{$text}\n\n";
        if (@file_put_contents($path, $entry, FILE_APPEND | LOCK_EX) === false) {
            error_log('Lagalag demo mail failed: could not write outbox entry.');
            return false;
        }
        return true;
    }
    require_once __DIR__ . '/lib/PHPMailer/Exception.php';
    require_once __DIR__ . '/lib/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/lib/PHPMailer/SMTP.php';

    $c = mail_config();
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $c['host'] ?? 'smtp.gmail.com';
        $mail->Port = (int) ($c['port'] ?? 587);
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Username = $c['username'];
        $mail->Password = $c['password'];
        $mail->Timeout = 20;
        // XAMPP's PHP has no CA list configured; Apache ships one.
        $cafile = $c['cafile'] ?? 'C:/xampp/apache/bin/curl-ca-bundle.crt';
        if (is_file($cafile)) {
            $mail->SMTPOptions = ['ssl' => ['cafile' => $cafile]];
        }
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($c['username'], $c['from_name'] ?? 'Lagalag Mountain Resort');
        $mail->addAddress($to, $name);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();
        return true;
    } catch (Throwable $error) {
        $detail = trim($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $error->getMessage());
        $password = (string) ($c['password'] ?? '');
        if ($password !== '') {
            $detail = str_replace($password, '[redacted]', $detail);
        }
        error_log('Lagalag mail failed: ' . ($detail !== '' ? $detail : 'SMTP delivery error'));
        return false;
    }
}

function send_code_email(array $guest, string $code, string $purpose): bool
{
    $email = build_code_email($guest, $code, $purpose);
    return send_mail(
        (string) ($guest['email'] ?? ''),
        (string) ($guest['name'] ?? ''),
        $email['subject'],
        $email['html'],
        $email['text']
    );
}

function send_booking_email(array $reservation): bool
{
    $email = build_booking_email($reservation);
    return send_mail(
        (string) ($reservation['email'] ?? ''),
        (string) ($reservation['guest_name'] ?? ''),
        $email['subject'],
        $email['html'],
        $email['text']
    );
}
