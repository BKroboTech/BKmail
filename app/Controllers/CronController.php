<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\Paths;
use App\Http\Request;
use App\Http\Response;
use App\Services\Background;
use App\Services\PushStore;

/**
 * GET /cron/tick?key=… — lets an external pinger (every minute) start the background
 * job when the hosting cron runs only every 15 minutes (SPEC §9B). Without the right
 * key the page does not exist.
 */
final class CronController
{
    private const MIN_GAP = 45;
    private const BUDGET = 25;

    public function tick(Request $request): Response
    {
        $store = new PushStore(App::db());
        $given = (string) $request->query('key', '');
        if ($given === '' || !hash_equals($store->cronKey(), $given)) {
            return Response::html('', 404);
        }
        $dir = Paths::storage('cache');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $lock = @fopen($dir . '/cron.lock', 'c+');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return Response::json(['ok' => true, 'skipped' => 'busy']);
        }
        try {
            $last = (int) trim((string) stream_get_contents($lock));
            if (Clock::now() - $last < self::MIN_GAP) {
                return Response::json(['ok' => true, 'skipped' => 'recent']);
            }
            ftruncate($lock, 0);
            rewind($lock);
            fwrite($lock, (string) Clock::now());
            if (PHP_SAPI !== 'cli') {
                @set_time_limit(self::BUDGET + 20);
            }
            $result = (new Background(App::db()))->run(Clock::now() + self::BUDGET);

            return Response::json(['ok' => true] + $result);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
