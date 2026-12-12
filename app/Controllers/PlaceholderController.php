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
    public function folders(Request $request): Response
    {
        return $this->page('folders', '0.4.0');
    }

    public function starred(Request $request): Response
    {
        return $this->page('starred', '0.4.0');
    }

    public function compose(Request $request): Response
    {
        return $this->page('compose', '0.6.0');
    }

    private function page(string $tab, string $version): Response
    {
        return Response::html(View::render('placeholder/index', [
            'title' => t('nav.' . $tab),
            'tab' => $tab,
            'version' => $version,
        ], 'layouts/app'));
    }
}
