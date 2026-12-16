<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OutgoingMessage;

/**
 * Sends a message for the signed-in user (SPEC §8.4). SmtpMailSender talks to the
 * real server; tests use a fake. Returns the raw message as sent, for the Sent folder.
 *
 * @throws MailSendException
 */
interface MailSender
{
    public function send(OutgoingMessage $message): string;
}
