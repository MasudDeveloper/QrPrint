<?php

namespace App\Support;

/**
 * Turns "1-5, 8, 8, 20-11" into a clean "1-5,8,11-20" so that the pages billed
 * are exactly the pages the printer agent receives.
 */
class PageRange
{
    private function __construct(public readonly string $value, public readonly int $count)
    {
    }

    /** Returns null when the text is not a page range or selects no page of the document. */
    public static function parse(string $text, int $maxPages): ?self
    {
        $text = strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9', '–' => '-', '—' => '-']);
        $text = preg_replace('/\s+/', '', $text);

        if (!preg_match('/^\d{1,6}(-\d{1,6})?(,\d{1,6}(-\d{1,6})?)*$/', $text)) {
            return null;
        }

        $pages = [];
        foreach (explode(',', $text) as $part) {
            $ends = array_map('intval', explode('-', $part));
            $start = max(1, min($ends));
            $end = min($maxPages, max($ends));
            for ($page = $start; $page <= $end; $page++) {
                $pages[$page] = true;
            }
        }

        if (!$pages) {
            return null;
        }

        ksort($pages);
        $ranges = [];
        foreach (array_keys($pages) as $page) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $page - 1) {
                $ranges[$last][1] = $page;
            } else {
                $ranges[] = [$page, $page];
            }
        }

        $value = implode(',', array_map(fn ($r) => $r[0] === $r[1] ? (string) $r[0] : "{$r[0]}-{$r[1]}", $ranges));

        return new self($value, count($pages));
    }
}
