<?php
/** @var string $body cleaned with Sanitizer::html() */
?>
<!doctype html>
<html data-theme="light">
<head>
<meta charset="utf-8">
<meta name="referrer" content="no-referrer">
<meta name="color-scheme" content="light">
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/mail-frame.css')) ?>">
</head>
<body>
<?= $body ?>
</body>
</html>
