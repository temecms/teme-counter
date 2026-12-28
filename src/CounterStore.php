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
    public function record(FigureHit $hit): void
    {
        $minute = $this->utcMinute(new DateTimeImmutable($hit->at));

        DB::table('counter_hits')->upsert(
            [
                'item_id' => $hit->itemId,
                'path' => $hit->path,
                'minute' => $minute,
                'shard' => random_int(0, 15),
                'hits' => 1,
            ],
            ['item_id', 'path', 'minute', 'shard'],
            ['hits' => DB::raw('counter_hits.hits + 1')],
        );
    }

    public function fold(DateTimeImmutable $now, DateTimeZone $siteZone): void
    {
        DB::transaction(function () use ($now, $siteZone): void {
            // Serialize folds without locking the buffer against new hits. The
            // deleted rows are the exact rows counted, even when a hit arrives late.
            DB::statement('LOCK TABLE counter_daily IN SHARE ROW EXCLUSIVE MODE');
            DB::statement(<<<'SQL'
                WITH folded AS (
                    DELETE FROM counter_hits
                    WHERE minute < ?
                    RETURNING item_id, minute, hits
                ), by_day AS (
                    SELECT item_id, (minute AT TIME ZONE 'UTC' AT TIME ZONE ?)::date AS day, minute, hits
                    FROM folded
                )
                INSERT INTO counter_daily (item_id, day, views, last_minute)
                SELECT item_id, day, sum(hits), max(minute)
                FROM by_day
                GROUP BY GROUPING SETS ((item_id, day), (day))
                HAVING GROUPING(item_id) = 1 OR item_id IS NOT NULL
                ON CONFLICT (item_id, day) DO UPDATE
                SET views = counter_daily.views + EXCLUDED.views,
                    last_minute = greatest(counter_daily.last_minute, EXCLUDED.last_minute)
                SQL, [$this->utcMinute($now), $siteZone->getName()]);
        });
    }

    public function prune(DateTimeImmutable $cutoff): void
    {
        DB::table('counter_daily')->where('day', '<', $cutoff->format('Y-m-d'))->delete();
    }

    /** Deletes the daily totals and the views still waiting to be folded. */
    public function deleteAll(): void
    {
        DB::transaction(function (): void {
            // The same lock, taken first, as a fold: neither can deadlock the other.
            DB::statement('LOCK TABLE counter_daily IN SHARE ROW EXCLUSIVE MODE');
            DB::table('counter_hits')->delete();
            DB::table('counter_daily')->delete();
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

        $counts->select('item_id')->selectRaw('sum(views) AS views')->groupBy('item_id');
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
        $daily = [];
        foreach ($rows as $row) {
            if ($row->views === null) {
                continue;
            }

            $id = $row->item_id ?? '';
            $totals[$id] = ($totals[$id] ?? 0) + (int) $row->views;
            if ($query->daily) {
                $daily[$id][$row->day] = (int) $row->views;
            }
        }

        $items = [];
        $site = null;
        if ($query->items === []) {
            $days = $daily[''] ?? [];
            ksort($days);
            $site = new ItemFigures($totals[''] ?? 0, daily: $days);
        } else {
            foreach ($totals as $id => $views) {
                $days = $daily[$id] ?? [];
                ksort($days);
                $items[$id] = new ItemFigures($views, daily: $days);
            }
        }

        return new FiguresAnswer($items, $site, $asOf->format(DATE_ATOM), FiguresFreshness::Minutes);
    }

    private function utcMinute(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:00');
    }
}
