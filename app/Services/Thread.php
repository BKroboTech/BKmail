<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MessageSummary;

/** Conversation helpers (SPEC §9E): messages belong together when their subjects match once reply prefixes are removed. */
final class Thread
{
    /** "Re: [x] Fwd: Hello" → "hello" */
    public static function normalize(string $subject): string
    {
        $subject = trim($subject);
        $previous = null;
        while ($previous !== $subject) {
            $previous = $subject;
            $subject = trim((string) preg_replace('/^(re|fwd?|aw|wg|yan|ynt|ilt)(\[\d+\])?\s*:\s*/iu', '', $subject));
        }

        return mb_strtolower((string) preg_replace('/\s+/u', ' ', $subject));
    }

    /**
     * How many messages of the list share each subject; keyed by normalized subject. Subjects seen once are left out.
     *
     * @param list<MessageSummary> $messages
     * @return array<string, int>
     */
    public static function counts(array $messages): array
    {
        $counts = [];
        foreach ($messages as $message) {
            $key = self::normalize($message->subject);
            if ($key !== '') {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        return array_filter($counts, static fn (int $n): bool => $n > 1);
    }
}
