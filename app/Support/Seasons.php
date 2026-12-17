<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Support\Carbon;

/**
 * Ramadan and Dhul Hijjah: when they start, how many nights, and which dates a
 * "30 days / last 10 / odd nights / remaining" gift covers.
 *
 * The admin sets the start date and number of nights (moon sighting changes
 * them every year); config/ramadan.php and config/dhul-hajj.php are only the
 * defaults. A gift's schedule is stored as "season:duration" (e.g. "ramadan:odd")
 * and the real dates are always worked out here on the server, never taken from
 * the browser.
 */
class Seasons
{
    public const SEASONS = [
        'ramadan' => ['label' => 'Ramadan', 'config' => 'ramadan', 'durations' => ['30', 'last10', 'odd', 'remaining']],
        'dhul-hajj' => ['label' => 'Dhul Hijjah', 'config' => 'dhul-hajj', 'durations' => ['10', 'remaining']],
    ];

    /** The 21st, 23rd, 25th, 27th and 29th nights of Ramadan. */
    public const ODD_NIGHTS = [21, 23, 25, 27, 29];

    /** Setting key prefix, e.g. ramadan_starts_at / dhul_hajj_nights. */
    private static function key(string $season, string $field): string
    {
        return str_replace('-', '_', $season).'_'.$field;
    }

    /** @return array{starts: Carbon, ends: Carbon, nights: int} */
    public static function window(string $season): array
    {
        $cfg = self::SEASONS[$season]['config'];
        $start = SiteSetting::get(self::key($season, 'starts_at'), (string) config($cfg.'.starts_at'));
        $nights = (int) SiteSetting::get(self::key($season, 'nights'), (string) config($cfg.'.nights'));
        $nights = max(1, min(40, $nights));

        $starts = self::parse($start) ?? Carbon::parse((string) config($cfg.'.starts_at'))->startOfDay();

        return ['starts' => $starts, 'ends' => $starts->copy()->addDays($nights - 1), 'nights' => $nights];
    }

    /**
     * Every date a duration covers (night n = the n-th day from the start).
     *
     * @return array<int, Carbon>
     */
    public static function dates(string $season, string $duration, ?Carbon $today = null): array
    {
        if (! isset(self::SEASONS[$season]) || ! in_array($duration, self::SEASONS[$season]['durations'], true)) {
            return [];
        }

        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $w = self::window($season);
        $all = [];

        for ($n = 1; $n <= $w['nights']; $n++) {
            $all[$n] = $w['starts']->copy()->addDays($n - 1);
        }

        $picked = match (true) {
            $duration === 'last10' => array_slice($all, -10, null, true),
            $duration === 'odd' => array_intersect_key($all, array_flip(self::ODD_NIGHTS)),
            $duration === 'remaining' => array_filter($all, fn (Carbon $d) => $d->gte($today)),
            default => $all, // '30' / '10' = the whole season
        };

        return array_values($picked);
    }

    /** Split "ramadan:odd" into [season, duration], or null if it is not a valid schedule. */
    public static function parseSchedule(?string $schedule): ?array
    {
        if (! $schedule || substr_count($schedule, ':') !== 1) {
            return null;
        }

        [$season, $duration] = explode(':', $schedule);

        return isset(self::SEASONS[$season]) && in_array($duration, self::SEASONS[$season]['durations'], true)
            ? [$season, $duration]
            : null;
    }

    /** A schedule is usable while at least one of its nights is still to come. */
    public static function usable(?string $schedule, ?Carbon $today = null): bool
    {
        $parsed = self::parseSchedule($schedule);

        if (! $parsed) {
            return false;
        }

        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        foreach (self::dates($parsed[0], $parsed[1], $today) as $d) {
            if ($d->gte($today)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One payment per night, never earlier than $earliest (nights already gone
     * are collected with the first payment), never on a weekend (moved to Monday),
     * with several nights landing on one day added together.
     *
     * @param  array<int, Carbon>  $dates
     * @return array<int, array{date: string, pence: int}>
     */
    public static function instalments(array $dates, int $penceEach, Carbon $earliest): array
    {
        $earliest = $earliest->copy()->startOfDay();
        $byDay = [];

        foreach ($dates as $d) {
            $day = $d->copy()->startOfDay();

            if ($day->lt($earliest)) {
                $day = $earliest->copy();
            }

            while ($day->isWeekend()) {
                $day->addDay();
            }

            $key = $day->toDateString();
            $byDay[$key] = ($byDay[$key] ?? 0) + $penceEach;
        }

        ksort($byDay);

        return array_map(fn ($date, $pence) => ['date' => $date, 'pence' => $pence], array_keys($byDay), $byDay);
    }

    /** "5 odd nights: 21 Mar to 29 Mar" - the plain-English note shown on receipts and in My Account. */
    public static function note(string $schedule): string
    {
        $parsed = self::parseSchedule($schedule);

        if (! $parsed) {
            return '';
        }

        $dates = self::dates($parsed[0], $parsed[1]);

        if ($dates === []) {
            return '';
        }

        $name = self::SEASONS[$parsed[0]]['label'].' '.[
            '30' => 'full month', '10' => 'first 10 nights', 'last10' => 'last 10 nights', 'odd' => 'odd nights', 'remaining' => 'remaining nights',
        ][$parsed[1]];
        $first = $dates[0];
        $last = end($dates);

        return count($dates).' nights ('.$name.'): '.$first->format('j M').' to '.$last->format('j M Y').', then it stops by itself';
    }

    private static function parse(?string $date): ?Carbon
    {
        try {
            return $date ? Carbon::parse($date)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
