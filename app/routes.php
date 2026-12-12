<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Http\Router;

/**
 * Route table. The setup wizard (/setup/{n}) is handled by the kernel before routing.
 */
return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);
};
