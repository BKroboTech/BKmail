<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Version;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;

/**
 * Start page for signed-in users. The inbox replaces it in v0.4.0.
 */
final class HomeController
{
    public function index(Request $request): Response
    {
        return Response::html(View::render('home/index', [
            'title' => App::config()->string('app.name', 'BKmail'),
            'email' => (string) App::auth()->user($request),
            'version' => Version::current(),
        ]));
    }
}
