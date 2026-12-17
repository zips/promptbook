<?php

declare(strict_types=1);

namespace Promptbook;

/** Prompt templates with {{ variables }}. */
final class Template
{
    public const PATTERN = '/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/';

    /** @return list<string> the variable names, in the order they first appear */
    public static function variables(string $body): array
    {
        preg_match_all(self::PATTERN, $body, $matches);
        return array_values(array_unique($matches[1]));
    }

    /**
     * Fill in the variables in one pass, so a value that itself contains {{ x }} is left as typed.
     * A variable with no value, or an empty one, stays in the text and is listed as missing.
     *
     * @param array<string, mixed> $values
     * @return array{text: string, missing: list<string>}
     */
    public static function render(string $body, array $values): array
    {
        $missing = [];
        $text = preg_replace_callback(self::PATTERN, static function (array $m) use ($values, &$missing): string {
            $value = $values[$m[1]] ?? null;
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
            $missing[$m[1]] = true;
            return $m[0];
        }, $body);
        return ['text' => (string) $text, 'missing' => array_keys($missing)];
    }
}
