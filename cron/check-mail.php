<?php

declare(strict_types=1);

/*
 * BKmail background job (SPEC §9B). Run it from the hosting's cron, every 15 minutes
 * (or as often as the hosting allows):
 *
 *     php /path/to/bkmail/cron/check-mail.php
 *
 * It sends mail that waited in the outbox and notifies the devices of every mailbox
 * whose owner switched background access on in Settings → Notifications.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\App;
use App\Core\Clock;
use App\Core\Paths;
use App\Core\SchemaUpdater;
use App\Services\Background;

if (!Paths::isInstalled()) {
    fwrite(STDERR, "BKmail is not installed yet.\n");
    exit(1);
}

SchemaUpdater::ensureCurrent(static fn () => App::db());
$lock = fopen(Paths::storage('cache') . '/cron.lock', 'c+');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // a pass is already running
}
fwrite(STDOUT, json_encode((new Background(App::db()))->run(Clock::now() + 240)) . "\n");
flock($lock, LOCK_UN);
