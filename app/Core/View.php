<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/**
 * Plain PHP templates from app/Views. A name such as "setup/step1" resolves to
 * app/Views/setup/step1.php. The layout receives the rendered template as $content.
 * Templates escape every value with e().
 */
final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/minimal'): string
    {
        $content = self::renderFile(self::resolve($template), $data);
        if ($layout === null) {
            return $content;
        }

        return self::renderFile(self::resolve($layout), ['content' => $content] + $data);
    }

    private static function resolve(string $name): string
    {
        if (preg_match('#^[a-z0-9_\-]+(/[a-z0-9_\-]+)*$#i', $name) !== 1) {
            throw new RuntimeException('Invalid view name.');
        }
        $file = Paths::root('app/Views/' . $name . '.php');
        if (!is_file($file)) {
            throw new RuntimeException('View not found: ' . $name);
        }

        return $file;
    }

    /** @param array<string, mixed> $data */
    private static function renderFile(string $__file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
