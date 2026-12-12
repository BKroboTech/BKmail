<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Version;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;

/**
 * Start page. Until sign-in exists (v0.2.0) it only confirms the installation.
 */
final class HomeController
{
    public function index(Request $request): Response
    {
        return Response::html(View::render('home/index', [
            'title' => App::config()->string('app.name', 'BKmail'),
            'notice' => Session::flash('notice'),
            'version' => Version::current(),
        ]));
    }
}
