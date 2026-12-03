<?php

namespace App\Support;

/**
 * Protection against "CSV / formula injection" in exported spreadsheets.
 *
 * Excel and Google Sheets treat a cell starting with = + - or @ as a
 * formula. A product named `=HYPERLINK("https://evil.test","Click")` would
 * run as a formula on the computer of whoever opens the export. Following
 * OWASP's advice, such text gets a leading apostrophe on export, which
 * spreadsheet apps show as plain text. The import removes that one
 * apostrophe again, so an export can be imported back unchanged.
 */
class SpreadsheetText
{
    /**
     * Characters that make a spreadsheet cell a formula (tab and carriage
     * return can be used to sneak one past simpler checks).
     */
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public static function protect(?string $value): ?string
    {
        return $value !== null && $value !== '' && in_array($value[0], self::FORMULA_STARTS, true)
            ? "'".$value
            : $value;
    }

    public static function unprotect(?string $value): ?string
    {
        return $value !== null && strlen($value) > 1 && $value[0] === "'" && in_array($value[1], self::FORMULA_STARTS, true)
            ? substr($value, 1)
            : $value;
    }
}
