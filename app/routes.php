<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\ComposeController;
use App\Controllers\MailboxController;
use App\Controllers\MessageController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Http\Router;

/**
 * Route table. Every route needs a signed-in user unless it says 'auth' => false.
 * The setup wizard (/setup/{n}) is handled by the kernel before routing.
 */
return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'show'], ['auth' => false]);
    $r->post('/login', [AuthController::class, 'login'], ['auth' => false]);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->post('/theme', [SettingsController::class, 'theme'], ['auth' => false]);

    $r->get('/', [MailboxController::class, 'index']);
    $r->get('/folders', [MailboxController::class, 'folders']);
    $r->get('/starred', [MailboxController::class, 'starred']);
    $r->get('/mail/status', [MailboxController::class, 'status']);
    $r->post('/mail/action', [MailboxController::class, 'action']);
    $r->get('/search', [SearchController::class, 'index']);
    $r->get('/message', [MessageController::class, 'show']);
    $r->get('/message/body', [MessageController::class, 'body']);
    $r->get('/message/attachment', [MessageController::class, 'attachment']);
    $r->get('/message/source', [MessageController::class, 'source']);
    $r->post('/message/images', [MessageController::class, 'allowImages']);
    $r->get('/compose', [ComposeController::class, 'show']);
    $r->post('/compose/send', [ComposeController::class, 'send']);
    $r->post('/compose/draft', [ComposeController::class, 'saveDraft']);
    $r->post('/compose/discard', [ComposeController::class, 'discard']);
    $r->get('/compose/contacts', [ComposeController::class, 'contacts']);
    $r->post('/settings/signature', [SettingsController::class, 'signature']);
    $r->get('/settings', [SettingsController::class, 'index']);
};
