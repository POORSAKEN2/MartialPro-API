<?php

namespace App\Services\Mail;

use PHPMailer\PHPMailer\Exception as PhpMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

/**
 * Thin wrapper around PHPMailer — the app's outbound mail path (replaces the
 * Laravel/Brevo mailer). Relays through SMTP using the MAIL_* env values, which
 * point at Gmail's SMTP (smtp.gmail.com) in production.
 *
 * Credentials live only in the environment; nothing here is hard-coded.
 */
class PhpMailerService
{
    /** Send a plain-text email. Throws on transport failure. */
    public function sendText(string $to, string $subject, string $body): void
    {
        $mailer = $this->make();
        $mailer->Subject = $subject;
        $mailer->Body = $body;
        $mailer->isHTML(false);
        $mailer->addAddress($to);

        try {
            $mailer->send();
        } catch (PhpMailerException $e) {
            throw new RuntimeException("Failed to send email: {$mailer->ErrorInfo}", 0, $e);
        }
    }

    /** Build a configured PHPMailer instance from MAIL_* env. */
    private function make(): PHPMailer
    {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = (string) env('MAIL_HOST', 'smtp.gmail.com');
        $mailer->Port = (int) env('MAIL_PORT', 587);
        $mailer->SMTPAuth = true;
        $mailer->Username = (string) env('MAIL_USERNAME');
        $mailer->Password = (string) env('MAIL_PASSWORD');

        // TLS on 587 (STARTTLS), SSL on 465.
        $encryption = (string) env('MAIL_ENCRYPTION', 'tls');
        $mailer->SMTPSecure = $encryption === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mailer->setFrom(
            (string) env('MAIL_FROM_ADDRESS', 'no-reply@martialpro.app'),
            (string) env('MAIL_FROM_NAME', 'MartialPro'),
        );

        $mailer->CharSet = PHPMailer::CHARSET_UTF8;

        return $mailer;
    }
}
