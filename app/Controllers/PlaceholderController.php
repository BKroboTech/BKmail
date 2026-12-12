<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Http\Request;
use App\Http\Response;

/**
 * Screens of the bottom menu that arrive in later versions (SPEC §14), so that the
 * app shell is complete from v0.3.0 on.
 */
final class PlaceholderController
{
    /** Reading a message arrives in v0.5.0; the list already links here. */
    public function message(Request $request): Response
    {
        return $this->page('inbox', '0.5.0', t('placeholder.message'));
    }

    public function compose(Request $request): Response
    {
        return $this->page('compose', '0.6.0', t('nav.compose'));
    }

    private function page(string $tab, string $version, string $title): Response
    {
        return Response::html(View::render('placeholder/index', [
            'title' => $title,
            'tab' => $tab,
            'version' => $version,
        ], 'layouts/app'));
    }
}
