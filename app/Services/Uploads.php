<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Paths;
use App\Models\Attachment;
use finfo;

/**
 * Attachments uploaded with the compose form (SPEC §6 "Yüklemeler"): limited by the
 * server's PHP settings, kept in storage/tmp only for the request, type sniffed
 * from the content.
 */
final class Uploads
{
    /** Tests hand over ordinary files; real requests only accept PHP uploads. */
    private static bool $plainFiles = false;

    /** @var list<string> files to remove at the end of the request */
    private array $stored = [];

    public static function acceptPlainFiles(bool $on): void
    {
        self::$plainFiles = $on;
    }

    /** Largest request the server accepts: the smaller of upload_max_filesize and post_max_size. */
    public static function limit(): int
    {
        $sizes = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))], static fn (int $b): bool => $b > 0);

        return $sizes === [] ? 0 : min($sizes);
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || !preg_match('/^(\d+(?:\.\d+)?)\s*([kmg]?)/i', $value, $m)) {
            return 0;
        }

        return (int) ((float) $m[1] * match (strtolower($m[2])) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        });
    }

    /**
     * Moves the uploads into storage/tmp.
     *
     * @param list<array{name: string, type: string, tmp: string, size: int, error: int}> $files
     * @return array{files: list<array{name: string, type: string, path: string}>, error: ?string} error: too_large | failed
     */
    public function store(array $files): array
    {
        $dir = Paths::storage('tmp');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $stored = [];
        foreach ($files as $file) {
            if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return ['files' => $stored, 'error' => 'too_large'];
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                return ['files' => $stored, 'error' => 'failed'];
            }
            $target = $dir . '/upload-' . bin2hex(random_bytes(12));
            $moved = is_uploaded_file($file['tmp'])
                ? move_uploaded_file($file['tmp'], $target)
                : (self::$plainFiles && is_file($file['tmp']) && copy($file['tmp'], $target));
            if (!$moved) {
                return ['files' => $stored, 'error' => 'failed'];
            }
            $this->stored[] = $target;
            $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file($target);
            $name = Attachment::cleanName($file['name']);
            $stored[] = [
                'name' => $name !== '' ? $name : 'ek',
                'type' => preg_match('#^[a-z0-9.+\-]+/[a-z0-9.+\-]+$#', $type) === 1 ? $type : 'application/octet-stream',
                'path' => $target,
            ];
        }

        return ['files' => $stored, 'error' => null];
    }

    /** Deletes what store() kept. */
    public function cleanup(): void
    {
        foreach ($this->stored as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->stored = [];
    }
}
