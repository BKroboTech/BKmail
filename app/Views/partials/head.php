<?php
/** @var string|null $title */
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="color-scheme" content="light dark">
<?php $forcedTheme = \App\Core\App::theme(); ?>
<?php if ($forcedTheme === 'auto'): ?>
<meta name="theme-color" content="#EEF5FB" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0A1628" media="(prefers-color-scheme: dark)">
<?php else: ?>
<meta name="theme-color" content="<?= $forcedTheme === 'dark' ? '#0A1628' : '#EEF5FB' ?>">
<?php endif; ?>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="<?= e(asset('icons/favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(asset('icons/apple-touch-icon.png')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e(t('app.name')) ?>">
<title><?= e(isset($title) && $title !== '' && $title !== t('app.name') ? $title . ' · ' . t('app.name') : t('app.name')) ?></title>
<link rel="preload" href="/assets/fonts/poppins/poppins-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/poppins/poppins-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
