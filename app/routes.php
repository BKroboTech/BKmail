<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\CalendarAccountController;
use App\Controllers\CalendarController;
use App\Controllers\ComposeController;
use App\Controllers\CronController;
use App\Controllers\FolderController;
use App\Controllers\MailboxController;
use App\Controllers\MessageController;
use App\Controllers\NotificationController;
use App\Controllers\OutboxController;
use App\Controllers\AutoReplyController;
use App\Controllers\ContactController;
use App\Controllers\LabelController;
use App\Controllers\RuleController;
use App\Controllers\TemplateController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Core\View;
use App\Http\Response;
use App\Http\Router;

/**
 * Route table. Every route needs a signed-in user unless it says 'auth' => false.
 * The setup wizard (/setup/{n}) is handled by the kernel before routing.
 */
return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'show'], ['auth' => false]);
    $r->post('/login', [AuthController::class, 'login'], ['auth' => false]);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/account/add', [AccountController::class, 'form']);
    $r->post('/account/add', [AccountController::class, 'add']);
    $r->post('/account/switch', [AccountController::class, 'switch']);
    $r->post('/theme', [SettingsController::class, 'theme'], ['auth' => false]);

    $r->get('/offline', static fn (): Response => Response::html(View::render('errors/offline', [
        'title' => t('offline.title'),
    ])), ['auth' => false]);

    $r->get('/', [MailboxController::class, 'index']);
    $r->get('/folders', [MailboxController::class, 'folders']);
    $r->post('/folders/create', [FolderController::class, 'create']);
    $r->post('/folders/rename', [FolderController::class, 'rename']);
    $r->post('/folders/delete', [FolderController::class, 'delete']);
    $r->get('/starred', [MailboxController::class, 'starred']);
    $r->get('/mail/sidebar', [MailboxController::class, 'sidebar']);
    $r->get('/mail/status', [MailboxController::class, 'status']);
    $r->post('/mail/action', [MailboxController::class, 'action']);
    $r->get('/search', [SearchController::class, 'index']);
    $r->get('/message', [MessageController::class, 'show']);
    $r->get('/message/body', [MessageController::class, 'body']);
    $r->get('/message/attachment', [MessageController::class, 'attachment']);
    $r->get('/message/attachments', [MessageController::class, 'attachments']);
    $r->get('/message/source', [MessageController::class, 'source']);
    $r->post('/message/images', [MessageController::class, 'allowImages']);
    $r->get('/compose', [ComposeController::class, 'show']);
    $r->post('/compose/send', [ComposeController::class, 'send']);
    $r->post('/compose/draft', [ComposeController::class, 'saveDraft']);
    $r->post('/compose/discard', [ComposeController::class, 'discard']);
    $r->get('/compose/contacts', [ComposeController::class, 'contacts']);
    $r->get('/settings', [SettingsController::class, 'index']);
    $r->post('/settings/mailbox', [SettingsController::class, 'mailbox']);
    $r->get('/settings/signature', [SettingsController::class, 'signature']);
    $r->post('/settings/signature', [SettingsController::class, 'saveSignature']);
    $r->get('/settings/images', [SettingsController::class, 'images']);
    $r->post('/settings/images', [SettingsController::class, 'removeImageSender']);
    $r->get('/settings/security', [SettingsController::class, 'security']);
    $r->post('/settings/devices', [SettingsController::class, 'removeDevice']);
    $r->post('/settings/devices/rename', [SettingsController::class, 'renameDevice']);
    $r->post('/settings/sessions', [SettingsController::class, 'closeSessions']);
    $r->get('/settings/notifications', [NotificationController::class, 'index']);
    $r->post('/settings/notifications/background', [NotificationController::class, 'background']);
    $r->post('/settings/notifications/privacy', [NotificationController::class, 'privacy']);
    $r->post('/push/subscribe', [NotificationController::class, 'subscribe']);
    $r->post('/push/remove', [NotificationController::class, 'remove']);
    $r->post('/push/test', [NotificationController::class, 'test']);
    $r->get('/outbox', [OutboxController::class, 'index']);
    $r->post('/outbox/recall', [OutboxController::class, 'recall']);
    $r->post('/outbox/send', [OutboxController::class, 'send']);
    $r->get('/cron/tick', [CronController::class, 'tick'], ['auth' => false]);
    $r->get('/settings/rules', [RuleController::class, 'index']);
    $r->get('/settings/rules/edit', [RuleController::class, 'edit']);
    $r->post('/settings/rules/save', [RuleController::class, 'save']);
    $r->post('/settings/rules/change', [RuleController::class, 'change']);
    $r->get('/settings/templates', [TemplateController::class, 'index']);
    $r->get('/settings/templates/edit', [TemplateController::class, 'edit']);
    $r->post('/settings/templates/save', [TemplateController::class, 'save']);
    $r->post('/settings/templates/delete', [TemplateController::class, 'delete']);
    $r->post('/mail/block', [MessageController::class, 'block']);
    $r->post('/mail/snooze', [MessageController::class, 'snooze']);
    $r->get('/settings/labels', [LabelController::class, 'index']);
    $r->get('/settings/labels/edit', [LabelController::class, 'edit']);
    $r->post('/settings/labels/save', [LabelController::class, 'save']);
    $r->post('/settings/labels/delete', [LabelController::class, 'delete']);
    $r->get('/settings/contacts', [ContactController::class, 'index']);
    $r->get('/settings/contacts/edit', [ContactController::class, 'edit']);
    $r->post('/settings/contacts/save', [ContactController::class, 'save']);
    $r->post('/settings/contacts/delete', [ContactController::class, 'delete']);
    $r->get('/settings/autoreply', [AutoReplyController::class, 'index']);
    $r->post('/settings/autoreply', [AutoReplyController::class, 'save']);
    $r->get('/settings/about', [SettingsController::class, 'about']);
    $r->get('/calendar', [CalendarController::class, 'index']);
    $r->get('/calendar/event', [CalendarController::class, 'form']);
    $r->post('/calendar/save', [CalendarController::class, 'save']);
    $r->get('/calendar/delete', [CalendarController::class, 'confirmDelete']);
    $r->post('/calendar/delete', [CalendarController::class, 'delete']);
    $r->post('/calendar/invite', [CalendarController::class, 'invite']);
    $r->get('/settings/calendar', [CalendarAccountController::class, 'index']);
    $r->post('/settings/calendar/client', [CalendarAccountController::class, 'client']);
    $r->get('/settings/calendar/connect', [CalendarAccountController::class, 'connect']);
    $r->get('/calendar/google/finish', [CalendarAccountController::class, 'finish']);
    $r->post('/settings/calendar/icloud', [CalendarAccountController::class, 'icloud']);
    $r->post('/settings/calendar/icloud/disconnect', [CalendarAccountController::class, 'icloudDisconnect']);
    $r->post('/settings/calendar/calendars', [CalendarAccountController::class, 'calendars']);
    $r->post('/settings/calendar/sync', [CalendarAccountController::class, 'sync']);
    $r->post('/settings/calendar/disconnect', [CalendarAccountController::class, 'disconnect']);
};
