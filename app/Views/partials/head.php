<?php
/** @var string|null $title */
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0B72B9" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0A1628" media="(prefers-color-scheme: dark)">
<title><?= e(isset($title) && $title !== '' && $title !== t('app.name') ? $title . ' · ' . t('app.name') : t('app.name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
