<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresItem;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Counter\CounterPlugin;
use Teme\Counter\CounterStore;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

it('buffers one view in one shard and normalizes the minute to UTC', function (): void {
    $this->plugin(__DIR__.'/..')->enable();
    $counter = new CounterPlugin(app(SettingsReader::class));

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
    $counter = new CounterPlugin(app(SettingsReader::class));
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
    $counter = new CounterPlugin(app(SettingsReader::class));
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

it('prunes days older than the configured number of calendar months', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $plugin->changeSettings('general', ['timezone' => 'UTC']);
    $plugin->changeSettings(['retention_months' => 'months-3']);
    $counter = new CounterPlugin(app(SettingsReader::class));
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
    $counter = new CounterPlugin(app(SettingsReader::class));
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:00:00Z'));
    expect($plugin->runJob('fold-hits')->state)->toBe('finished');
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:01:00Z'));

    $this->actingAs(Auth::getProvider()->retrieveById($this->person('administrator')->id))
        ->post(route('plugins.actions.run', ['code' => 'counter', 'action' => 'delete-counts']), ['confirmed' => true])
        ->assertInertiaFlash('toast.type', 'success');

    $this->assertDatabaseCount('counter_daily', 0);
    $this->assertDatabaseCount('counter_hits', 0);
});

it('keeps every count when the deletion was not confirmed', function (): void {
    $plugin = $this->plugin(__DIR__.'/..')->enable();
    $counter = new CounterPlugin(app(SettingsReader::class));
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:00:00Z'));
    expect($plugin->runJob('fold-hits')->state)->toBe('finished');
    $counter->hit(new FigureHit('/', null, '2026-02-14T10:01:00Z'));

    $this->actingAs(Auth::getProvider()->retrieveById($this->person('administrator')->id))
        ->post(route('plugins.actions.run', ['code' => 'counter', 'action' => 'delete-counts']))
        ->assertInertiaFlash('toast.message', 'Confirm that you want to run “Delete all counts”.');

    $this->assertDatabaseCount('counter_daily', 1);
    $this->assertDatabaseCount('counter_hits', 1);
});
