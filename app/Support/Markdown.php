<?php

namespace App\Support;

/**
 * Email bodies are written in Markdown. Text typed by users (shop, product,
 * file and people's names) must not be read as Markdown, or a shop named
 * `[Verify your account](https://evil.test)` would put a convincing link
 * into an email sent from our domain. escape() backslash-escapes every
 * Markdown character, so the text shows exactly as typed.
 */
class Markdown
{
    public static function escape(?string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', (string) $text);
    }
}
