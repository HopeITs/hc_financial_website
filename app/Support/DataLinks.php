<?php

namespace App\Support;

/**
 * Where the data of HC HR and HC Tracking is read from (finance request of 2026-12-03). HC Hub (HopeITs/hc-hub) joins
 * both in one database, keeping HR's ids for employees, programs, cities and centers and Tracking's tables as they
 * were: once its database is named (HUB_DB_DATABASE), every link reads the Hub through the `hub` connection; until
 * then, the two old databases through `hr` and `tracking`. Changing over is a change of the .env only.
 */
final class DataLinks
{
    public const HUB = 'hub';

    public const HR = 'hr';

    public const TRACKING = 'tracking';

    /** The Hub is set up, and the links read it. */
    public static function usesHub(): bool
    {
        return (string) config('database.connections.'.self::HUB.'.database') !== '';
    }

    /** The connection HR's data (employees, contracts, positions, programs, cities, centers) is read through. */
    public static function hr(): string
    {
        return self::usesHub() ? self::HUB : self::HR;
    }

    /** The connection Tracking's data (agreements, instalments, transfers, proposals and their places) is read through. */
    public static function tracking(): string
    {
        return self::usesHub() ? self::HUB : self::TRACKING;
    }

    /** The .env setting that names the database read for HR's data, for the messages to IT. */
    public static function hrSetting(): string
    {
        return self::usesHub() ? 'HUB_DB_DATABASE' : 'HR_DB_DATABASE';
    }
}
