<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresItem;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Counter\CounterPlugin;
use Teme\Counter\CounterStore;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

/** The plugin built by hand, for hits and figures; its jobs run as Teme builds it. */
function counterPlugin(): CounterPlugin
{
    return new CounterPlugin(app(SettingsReader::class), new class implements FiguresCache
    {
        public function clear(): bool
        {
            throw new LogicException('Only the job clears Teme’s figures.');
        }
    });
}

it('buffers one view in one shard and normalizes the minute to UTC', function (): void {
    $this->plugin(__DIR__.'/..')->enable();
    $counter = counterPlugin();

    $counter->hit(new FigureHit('/archive', null, '2026-12-09T23:01:43-02:00'));

    $this->assertDatabaseCount('counter_hits', 1);
    $this->assertDatabaseHas('counter_hits', [
        'item_id' => null,
        'path' => '/archive',
        'minute' => '2026-12-10 01:01:00',
        'hits' => 1,
    ]);
    expect((int) DB::table('counter_hits')->value('shard'))->toBeBetween(0, 15);
    $this->assertDatabaseCount('counter_daily', 0);
});

it('folds all shards exactly once and reports item and site totals', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $plugin->changeSettings('general', ['timezone' => 'Africa/Lagos']);
    $counter = counterPlugin();
    $item = $this->publish('Read article');
    $unread = $this->publish('Unread article');

    for ($shard = 0; $shard < 16; $shard++) {
        DB::table('counter_hits')->insert([
            'item_id' => $item->id,
            'path' => '/read',
            'minute' => '2026-02-14 23:58:00',
            'shard' => $shard,
            'hits' => 2,
        ]);
    }
    $counter->hit(new FigureHit('/read-alias', $item->id, '2026-02-13T23:58:03Z'));
    $counter->hit(new FigureHit('/archive', null, '2026-02-14T23:58:41Z'));

    expect($plugin->runJob('fold-hits')->state)->toBe('finished')
        ->and($plugin->runJob('fold-hits')->state)->toBe('finished');

    $this->assertDatabaseCount('counter_hits', 0);
    $this->assertDatabaseCount('counter_daily', 4);

    $items = [new FiguresItem($item, ['/read']), new FiguresItem($unread, ['/unread'])];
    $site = $counter->figures(new FiguresQuery([], '2026-02-14', '2026-02-15', true));
    $siteTotal = $counter->figures(new FiguresQuery([], '2026-02-14', '2026-02-14'));
    $byItem = $counter->figures(new FiguresQuery($items, '2026-02-14', '2026-02-15', true));
    $itemTotals = $counter->figures(new FiguresQuery($items, '2026-02-14', '2026-02-15'));

    expect($site->site->views)->toBe(34)
        ->and($site->site->daily)->toBe(['2026-02-14' => 1, '2026-02-15' => 33])
        ->and($site->site->visitors)->toBeNull()
        ->and($site->site->dailyVisitors)->toBe([])
        ->and($site->asOf)->toBe('2026-02-14T23:59:00+00:00')
        ->and($site->freshness)->toBe(FiguresFreshness::Minutes)
        ->and($siteTotal->site->views)->toBe(1)
        ->and($siteTotal->site->daily)->toBe([]);

    expect(array_keys($byItem->items))->toBe([$item->id])
        ->and($byItem->site)->toBeNull()
        ->and($byItem->items[$item->id]->views)->toBe(33)
        ->and($byItem->items[$item->id]->daily)->toBe(['2026-02-14' => 1, '2026-02-15' => 32])
        ->and($itemTotals->items[$item->id]->daily)->toBe([]);
});

it('increments nullable buckets and leaves the cutoff minute buffered', function (): void {
    $this->plugin(__DIR__.'/..')->enable();
    $counter = counterPlugin();
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('2026-02-15T00:00:37Z');

    for ($view = 0; $view < 33; $view++) {
        $counter->hit(new FigureHit('/archive', null, '2026-02-14T23:59:45Z'));
    }
    $counter->hit(new FigureHit('/current', null, '2026-02-15T00:00:03Z'));

    (new CounterStore)->fold($now, $utc);

    $this->assertDatabaseCount('counter_hits', 1);
    $this->assertDatabaseHas('counter_hits', ['path' => '/current']);
    $this->assertDatabaseHas('counter_daily', ['day' => '2026-02-14', 'item_id' => null, 'views' => 33]);

    $counter->hit(new FigureHit('/archive', null, '2026-02-14T23:59:58Z'));
    (new CounterStore)->fold($now, $utc);

    $this->assertDatabaseCount('counter_daily', 1);
    $this->assertDatabaseHas('counter_daily', ['day' => '2026-02-14', 'item_id' => null, 'views' => 34]);
});

it('counts each reader once a day, for the site and for each item, and keeps no code after the day', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $plugin->changeSettings('general', ['timezone' => 'Africa/Lagos']);
    $zone = new DateTimeZone('Africa/Lagos');
    $counter = counterPlugin();
    $first = $this->publish('First article');
    $second = $this->publish('Second article');
    $view = fn (?string $item, string $visitor, string $at = '2026-02-14T10:00:00Z') => $counter->hit(new FigureHit('/'.($item ?? 'archive'), $item, $at, $visitor));

    // Ada reads both articles and the first again an hour on; Ben reads the first and a list.
    $view($first->id, 'ada');
    $view($second->id, 'ada');
    (new CounterStore)->fold(new DateTimeImmutable('2026-02-14T10:30:00Z'), $zone);
    $view($first->id, 'ada', '2026-02-14T11:00:00Z');
    $view($first->id, 'ben', '2026-02-14T11:00:00Z');
    $view(null, 'ben', '2026-02-14T11:00:00Z');
    (new CounterStore)->fold(new DateTimeImmutable('2026-02-14T12:00:00Z'), $zone);

    $items = [new FiguresItem($first, ['/first']), new FiguresItem($second, ['/second'])];
    $site = $counter->figures(new FiguresQuery([], '2026-02-14', '2026-02-14', true))->site;
    $byItem = $counter->figures(new FiguresQuery($items, '2026-02-14', '2026-02-14', true))->items;

    expect([$site->views, $site->visitors, $site->dailyVisitors])->toBe([5, 2, ['2026-02-14' => 2]])
        ->and([$byItem[$first->id]->views, $byItem[$first->id]->visitors])->toBe([3, 2])
        ->and([$byItem[$second->id]->views, $byItem[$second->id]->visitors])->toBe([1, 1]);
    $this->assertDatabaseCount('counter_visitors', 5);

    // 23:30 in London is the next day in Lagos: the codes of the 14th go, its counts stay.
    $view(null, 'ada-tomorrow', '2026-02-14T23:30:00Z');
    (new CounterStore)->fold(new DateTimeImmutable('2026-02-14T23:32:00Z'), $zone);

    expect(DB::table('counter_visitors')->pluck('visitor')->all())->toBe(['ada-tomorrow']);

    // Two days are counted one by one, and their readers are never said to be different people.
    $both = $counter->figures(new FiguresQuery([], '2026-02-14', '2026-02-15', true))->site;

    expect($both->dailyVisitors)->toBe(['2026-02-14' => 2, '2026-02-15' => 1])
        ->and($both->visitors)->toBeNull();
});

it('leaves visitors unknown, not zero, for views without a code and for days before it counted them', function (): void {
    $this->plugin(__DIR__.'/..')->enable();
    $counter = counterPlugin();
    DB::table('counter_daily')->insert(['item_id' => null, 'day' => '2026-02-13', 'views' => 7, 'last_minute' => '2026-02-13 10:00:00']);
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:00:00Z'));
    (new CounterStore)->fold(new DateTimeImmutable('2026-02-14T10:05:00Z'), new DateTimeZone('UTC'));

    $site = $counter->figures(new FiguresQuery([], '2026-02-13', '2026-02-14', true))->site;

    expect($site->daily)->toBe(['2026-02-13' => 7, '2026-02-14' => 1])
        ->and($site->dailyVisitors)->toBe([]);
});

it('prunes days older than the configured number of calendar months', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $plugin->changeSettings('general', ['timezone' => 'UTC']);
    $plugin->changeSettings(['retention_months' => 'months-3']);
    $counter = counterPlugin();
    $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
    $expired = $today->modify('-4 months');
    $kept = $today->modify('-2 months');
    $counter->hit(new FigureHit('/', null, $expired->format(DATE_ATOM)));
    $counter->hit(new FigureHit('/', null, $kept->format(DATE_ATOM)));
    expect($plugin->runJob('fold-hits')->state)->toBe('finished');

    expect($plugin->runJob('prune-counts')->state)->toBe('finished');

    $this->assertDatabaseMissing('counter_daily', ['day' => $expired->format('Y-m-d')]);
    $this->assertDatabaseHas('counter_daily', ['day' => $kept->format('Y-m-d'), 'views' => 1]);
});

it('deletes daily totals and waiting views once the person confirms', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $counter = counterPlugin();
    $today = gmdate('Y-m-d');
    $counter->hit(new FigureHit('/', null, $today.'T00:00:00Z', 'ada'));
    expect($plugin->runJob('fold-hits')->state)->toBe('finished');
    $counter->hit(new FigureHit('/', null, $today.'T00:01:00Z', 'ben'));
    // What Teme keeps of the numbers goes too.
    DB::table('item_figures')->insert(['item_id' => null, 'day' => $today, 'views' => 9, 'visitors' => 4, 'fetched_at' => now()]);

    $this->actingAs(Auth::getProvider()->retrieveById($this->person('administrator')->id))
        ->post(route('plugins.actions.run', ['code' => 'counter', 'action' => 'delete-counts']), ['confirmed' => true])
        ->assertInertiaFlash('toast.type', 'success');

    $this->assertDatabaseCount('counter_daily', 0);
    $this->assertDatabaseCount('counter_hits', 0);
    $this->assertDatabaseCount('counter_visitors', 0);
    $this->assertDatabaseCount('item_figures', 0);
});

it('keeps every count when the deletion was not confirmed', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $counter = counterPlugin();
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:00:00Z'));
    expect($plugin->runJob('fold-hits')->state)->toBe('finished');
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:01:00Z'));

    $this->actingAs(Auth::getProvider()->retrieveById($this->person('administrator')->id))
        ->post(route('plugins.actions.run', ['code' => 'counter', 'action' => 'delete-counts']))
        ->assertInertiaFlash('toast.message', 'Confirm that you want to run “Delete all counts”.');

    $this->assertDatabaseCount('counter_daily', 1);
    $this->assertDatabaseCount('counter_hits', 1);
});
