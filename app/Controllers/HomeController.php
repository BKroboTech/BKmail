<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\DateFormat;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;

/**
 * Inbox screen. v0.3.0 draws its frame (header and bottom menu); the message
 * list arrives in v0.4.0.
 */
final class HomeController
{
    public function index(Request $request): Response
    {
        return Response::html(View::render('home/index', [
            'title' => t('inbox.title'),
            'email' => (string) App::auth()->user($request),
            'today' => DateFormat::long(Clock::now()),
            'tab' => 'inbox',
        ], 'layouts/app'));
    }
}
