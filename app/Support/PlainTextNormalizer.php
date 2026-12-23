<?php

namespace App\Support;

class PlainTextNormalizer
{
    /**
     * Decode semicolon-terminated HTML entities (including double-escaped values
     * such as "&amp;amp;") into plain UTF-8 text.
     */
    public static function decodeHtmlEntities(?string $value): string
    {
        $text = (string) ($value ?? '');
        if ($text === '' || !str_contains($text, '&')) {
            return $text;
        }

        for ($pass = 0; $pass < 3; $pass++) {
            $decoded = preg_replace_callback(
                '/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]{1,31});/i',
                static function (array $matches): string {
                    $entity = html_entity_decode($matches[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($entity === "\u{00A0}") {
                        return ' ';
                    }
                    return $entity;
                },
                $text
            );

            if ($decoded === null || $decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        return $text;
    }

    /**
     * Decode HTML entities while preserving null values.
     */
    public static function decodeNullableHtmlEntities(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::decodeHtmlEntities((string) $value);
    }
}
