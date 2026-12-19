<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translations from lang/{locale}.json. Missing keys fall back to Turkish and are
 * logged once per request.
 */
final class I18n
{
    public const LOCALES = ['tr', 'en', 'de'];
    public const FALLBACK = 'tr';

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    /** @var array<string, true> */
    private array $reportedMissing = [];

    private string $locale = self::FALLBACK;

    public function __construct(private string $langDir, string $locale = self::FALLBACK)
    {
        $this->setLocale($locale);
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && in_array($locale, self::LOCALES, true);
    }

    public function setLocale(string $locale): void
    {
        $this->locale = self::isSupported($locale) ? $locale : self::FALLBACK;
    }

    public function locale(): string
    {
        return $this->locale;
    }

    /** @param array<string, string|int|float> $params */
    public function t(string $key, array $params = []): string
    {
        $text = $this->catalog($this->locale)[$key] ?? null;
        if ($text === null) {
            $text = $this->catalog(self::FALLBACK)[$key] ?? null;
            if (!isset($this->reportedMissing[$this->locale . ':' . $key])) {
                $this->reportedMissing[$this->locale . ':' . $key] = true;
                Logger::warning('Missing translation key', ['locale' => $this->locale, 'key' => $key]);
            }
        }
        if ($text === null) {
            return $key;
        }
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    public function has(string $key): bool
    {
        return isset($this->catalog($this->locale)[$key]);
    }

    /** @return array<string, string> */
    public function catalog(string $locale): array
    {
        if (!isset($this->catalogs[$locale])) {
            $file = $this->langDir . '/' . $locale . '.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $catalog = [];
            if (is_array($data)) {
                foreach ($data as $key => $value) {
                    if (is_string($key) && is_scalar($value)) {
                        $catalog[$key] = (string) $value;
                    }
                }
            }
            $this->catalogs[$locale] = $catalog;
        }

        return $this->catalogs[$locale];
    }
}
