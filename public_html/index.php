<?php

declare(strict_types=1);

/*
 * BKmail front controller — the only PHP entry point in the web root.
 */

/** @var \App\Core\Kernel $kernel */
$kernel = require dirname(__DIR__) . '/app/bootstrap.php';

$request = \App\Http\Request::fromGlobals();
$kernel->handle($request)->send($request->method() !== 'HEAD');
