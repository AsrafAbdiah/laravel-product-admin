<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Dates as people in the shops read them, in BANDAROS_TIMEZONE.
 *
 * The database and the API keep UTC, so nothing stored depends on this
 * setting. Use it wherever a date or time of day is shown; "5 minutes ago"
 * is the same everywhere and doesn't need it.
 */
class LocalTime
{
    /**
     * @return ($date is null ? null : Carbon)
     */
    public static function of(?DateTimeInterface $date): ?Carbon
    {
        return $date ? Carbon::instance($date)->setTimezone(config('bandaros.timezone')) : null;
    }

    public static function now(): Carbon
    {
        return self::of(now());
    }
}
