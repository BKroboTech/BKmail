<?php
/** @var int|null $logoSize */
$logoSize ??= 96;
?>
<svg class="logo" width="<?= e($logoSize) ?>" height="<?= e($logoSize) ?>" viewBox="0 0 96 96" role="img" aria-label="<?= e(t('login.logo')) ?>">
  <rect class="logo__bg" width="96" height="96" rx="24"></rect>
  <rect class="logo__paper" x="20" y="22" width="56" height="40" rx="8"></rect>
  <path class="logo__flap" d="M22 26l26 19 26-19" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"></path>
  <circle class="logo__dot" cx="74" cy="24" r="10" stroke-width="3"></circle>
  <text x="48" y="84" text-anchor="middle" class="logo__text"><tspan class="logo__bk">BK</tspan><tspan class="logo__mail">mail</tspan></text>
</svg>
