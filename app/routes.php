<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Controllers\PlaceholderController;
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

    $r->get('/', [HomeController::class, 'index']);
    $r->get('/folders', [PlaceholderController::class, 'folders']);
    $r->get('/starred', [PlaceholderController::class, 'starred']);
    $r->get('/compose', [PlaceholderController::class, 'compose']);
    $r->get('/settings', [SettingsController::class, 'index']);
};
