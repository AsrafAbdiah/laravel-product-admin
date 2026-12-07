<?php

namespace App\Support;

/**
 * One or two letters standing in for a picture: "Desk Lamp" becomes "DL".
 */
class Initials
{
    public static function of(string $name): string
    {
        // Words that start with a letter, so '27" IPS Monitor' gives "IM", not "2I".
        preg_match_all('/(?<![\p{L}\p{N}])\p{L}[\p{L}\p{N}]*/u', $name, $matches);
        $words = $matches[0];

        $letters = match (true) {
            count($words) >= 2 => mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1),
            count($words) === 1 => mb_substr($words[0], 0, 2),
            default => mb_substr(trim($name), 0, 2),
        };

        return mb_strtoupper($letters);
    }
}
