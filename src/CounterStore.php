<?php

/**
 * Stores beacon hits and reads or updates the plugin's own daily totals.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Counter;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresItem;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\ItemFigures;

final class CounterStore
{
    /**
     * Keeps one view, and whether its reader is new today: to the site, and
     * to the item it shows.
     */
    public function record(FigureHit $hit, DateTimeZone $siteZone): void
    {
        $at = new DateTimeImmutable($hit->at);
        $day = $at->setTimezone($siteZone)->format('Y-m-d');

        DB::transaction(function () use ($hit, $at, $day): void {
            DB::table('counter_hits')->upsert(
                [
                    'item_id' => $hit->itemId,
                    'path' => $hit->path,
                    'minute' => $this->utcMinute($at),
                    'shard' => random_int(0, 15),
                    'hits' => 1,
                    'visitors' => $hit->itemId === null ? null : $this->newVisitor($hit->visitor, $day, $hit->itemId),
                    'site_visitors' => $this->newVisitor($hit->visitor, $day, null),
                ],
                ['item_id', 'path', 'minute', 'shard'],
                [
                    'hits' => DB::raw('counter_hits.hits + 1'),
                    'visitors' => DB::raw(self::added('counter_hits', 'visitors')),
                    'site_visitors' => DB::raw(self::added('counter_hits', 'site_visitors')),
                ],
            );
        });
    }

    public function fold(DateTimeImmutable $now, DateTimeZone $siteZone): void
    {
        DB::transaction(function () use ($now, $siteZone): void {
            // Serialize folds without locking the buffer against new hits. The
            // deleted rows are the exact rows counted, even when a hit arrives late.
            DB::statement('LOCK TABLE counter_daily IN SHARE ROW EXCLUSIVE MODE');
            $visitors = self::added('counter_daily', 'visitors');
            DB::statement(<<<SQL
                WITH folded AS (
                    DELETE FROM counter_hits
                    WHERE minute < ?
                    RETURNING item_id, minute, hits, visitors, site_visitors
                ), by_day AS (
                    SELECT item_id, (minute AT TIME ZONE 'UTC' AT TIME ZONE ?)::date AS day, minute, hits, visitors, site_visitors
                    FROM folded
                )
                INSERT INTO counter_daily (item_id, day, views, visitors, last_minute)
                SELECT item_id, day, sum(hits), CASE WHEN GROUPING(item_id) = 1 THEN sum(site_visitors) ELSE sum(visitors) END, max(minute)
                FROM by_day
                GROUP BY GROUPING SETS ((item_id, day), (day))
                HAVING GROUPING(item_id) = 1 OR item_id IS NOT NULL
                ON CONFLICT (item_id, day) DO UPDATE
                SET views = counter_daily.views + EXCLUDED.views,
                    visitors = {$visitors},
                    last_minute = greatest(counter_daily.last_minute, EXCLUDED.last_minute)
                SQL, [$this->utcMinute($now), $siteZone->getName()]);

            // The codes are for one day: once it is over, only the counts stay.
            DB::table('counter_visitors')->where('day', '<', $now->setTimezone($siteZone)->format('Y-m-d'))->delete();
        });
    }

    public function prune(DateTimeImmutable $cutoff): void
    {
        DB::table('counter_daily')->where('day', '<', $cutoff->format('Y-m-d'))->delete();
    }

    /** Deletes the daily totals, the views still waiting to be folded and today's codes. */
    public function deleteAll(): void
    {
        DB::transaction(function (): void {
            // The same lock, taken first, as a fold: neither can deadlock the other.
            DB::statement('LOCK TABLE counter_daily IN SHARE ROW EXCLUSIVE MODE');
            DB::table('counter_hits')->delete();
            DB::table('counter_daily')->delete();
            DB::table('counter_visitors')->delete();
        });
    }

    /** Returns the totals and freshness from one PostgreSQL snapshot. */
    public function figures(FiguresQuery $query): FiguresAnswer
    {
        $watermark = DB::table('counter_daily')->whereNull('item_id')->selectRaw('max(last_minute) AS latest');
        $counts = DB::table('counter_daily')->whereBetween('day', [$query->from, $query->to]);

        if ($query->items === []) {
            $counts->whereNull('item_id');
        } else {
            $counts->whereIn('item_id', array_map(fn (FiguresItem $item): string => $item->item->id, $query->items));
        }

        $counts->select('item_id')->selectRaw('sum(views) AS views, sum(visitors) AS visitors')->groupBy('item_id');
        if ($query->daily) {
            $counts->addSelect('day')->groupBy('day');
        }

        $rows = DB::query()
            ->fromSub($watermark, 'watermark')
            ->leftJoinSub($counts, 'counts', fn (JoinClause $join) => $join->whereRaw('true'))
            ->get();

        $latest = $rows->first()->latest;
        $asOf = $latest === null
            ? new DateTimeImmutable('@0')
            : new DateTimeImmutable($latest.' UTC')->modify('+1 minute');

        $totals = [];
        $visitors = [];
        $daily = [];
        $dailyVisitors = [];
        foreach ($rows as $row) {
            if ($row->views === null) {
                continue;
            }

            $id = $row->item_id ?? '';
            $totals[$id] = ($totals[$id] ?? 0) + (int) $row->views;

            // Two days' codes can't be compared, so how many different readers a longer span had isn't known.
            if ($query->from === $query->to && $row->visitors !== null) {
                $visitors[$id] = (int) $row->visitors;
            }

            if ($query->daily) {
                $daily[$id][$row->day] = (int) $row->views;

                if ($row->visitors !== null) {
                    $dailyVisitors[$id][$row->day] = (int) $row->visitors;
                }
            }
        }

        $answer = function (string $id) use ($totals, $visitors, $daily, $dailyVisitors): ItemFigures {
            $days = $daily[$id] ?? [];
            $readers = $dailyVisitors[$id] ?? [];
            ksort($days);
            ksort($readers);

            return new ItemFigures($totals[$id] ?? 0, $visitors[$id] ?? null, $days, $readers);
        };

        $items = [];
        $site = null;
        if ($query->items === []) {
            $site = $answer('');
        } else {
            foreach (array_keys($totals) as $id) {
                $items[$id] = $answer((string) $id);
            }
        }

        return new FiguresAnswer($items, $site, $asOf->format(DATE_ATOM), FiguresFreshness::Minutes);
    }

    /**
     * 1 when this code is the first of its reader that day, for the item or,
     * with none, for the site; 0 when it isn't; null when there is no code.
     */
    private function newVisitor(?string $visitor, string $day, ?string $itemId): ?int
    {
        return $visitor === null
            ? null
            : DB::table('counter_visitors')->insertOrIgnore(['day' => $day, 'item_id' => $itemId, 'visitor' => $visitor]);
    }

    /** A column with the new row's number added, still null while neither has one. */
    private static function added(string $table, string $column): string
    {
        return "CASE WHEN {$table}.{$column} IS NULL THEN EXCLUDED.{$column} ELSE {$table}.{$column} + coalesce(EXCLUDED.{$column}, 0) END";
    }

    private function utcMinute(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:00');
    }
}
