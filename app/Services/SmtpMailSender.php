<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Models\OutgoingMessage;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sending through the configured SMTP server with PHPMailer (SPEC §3, §8.4).
 *
 * @phpstan-import-type Server from SmtpService
 */
final class SmtpMailSender implements MailSender
{
    private const TIMEOUT = 30;

    /** @param Server $server */
    public function __construct(
        private array $server,
        private string $email,
        private string $password,
    ) {
    }

    public function send(OutgoingMessage $message): string
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $this->server['host'];
            $mail->Port = $this->server['port'];
            $mail->SMTPSecure = $this->server['encryption'] === 'starttls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $mail->SMTPAutoTLS = false;
            $mail->SMTPAuth = true;
            $mail->Username = $this->email;
            $mail->Password = $this->password;
            $mail->Timeout = self::TIMEOUT;
            $mail->SMTPOptions = ['ssl' => [
                'verify_peer' => $this->server['verify_tls'],
                'verify_peer_name' => $this->server['verify_tls'],
                'allow_self_signed' => !$this->server['verify_tls'],
            ]];
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
            $mail->XMailer = 'BKmail';
            $domain = substr((string) strrchr($this->email, '@'), 1);
            $mail->Hostname = $domain !== '' ? $domain : 'localhost';
            $mail->MessageID = '<' . bin2hex(random_bytes(12)) . '@' . $mail->Hostname . '>';

            $mail->setFrom($this->email);
            foreach ($message->to as $a) {
                $mail->addAddress($a['email'], $a['name']);
            }
            foreach ($message->cc as $a) {
                $mail->addCC($a['email'], $a['name']);
            }
            foreach ($message->bcc as $a) {
                $mail->addBCC($a['email'], $a['name']);
            }
            $mail->Subject = $message->subject;
            $mail->isHTML(true);
            $mail->Body = $message->html;
            $mail->AltBody = $message->text;
            if ($message->inReplyTo !== null) {
                $mail->addCustomHeader('In-Reply-To', $message->inReplyTo);
            }
            if ($message->references !== []) {
                $mail->addCustomHeader('References', implode(' ', $message->references));
            }
            foreach ($message->headers as $name => $value) {
                $mail->addCustomHeader($name, $value);
            }
            foreach ($message->attachments as $file) {
                if (isset($file['path'])) {
                    $mail->addAttachment($file['path'], $file['name'], PHPMailer::ENCODING_BASE64, $file['type']);
                } else {
                    $mail->addStringAttachment($file['bytes'] ?? '', $file['name'], PHPMailer::ENCODING_BASE64, $file['type']);
                }
            }

            $mail->send();

            return self::withBcc($mail->getSentMIMEMessage(), $message);
        } catch (MailerException $e) {
            $kind = self::kind($mail->ErrorInfo . ' ' . $e->getMessage());
            Logger::warning('SMTP send failed', ['kind' => $kind, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            throw new MailSendException($kind, $e->getMessage(), $e);
        } finally {
            $mail->smtpClose();
        }
    }

    /** The Sent copy keeps the Bcc line, as mail programs do; the SMTP copy never has it. */
    public static function withBcc(string $raw, OutgoingMessage $message): string
    {
        if ($message->bcc === []) {
            return $raw;
        }
        $list = implode(', ', array_map(static fn (array $a): string => $a['email'], $message->bcc));

        return 'Bcc: ' . $list . "\r\n" . $raw;
    }

    private static function kind(string $error): string
    {
        $error = strtolower($error);

        return match (true) {
            str_contains($error, 'authenticate') => MailSendException::AUTH,
            str_contains($error, 'recipients failed'), str_contains($error, 'recipient') => MailSendException::RECIPIENT,
            str_contains($error, 'connect') => MailSendException::CONNECT,
            default => MailSendException::OTHER,
        };
    }
}
