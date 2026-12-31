<?php

/**
 * Supplies Teme's figures slot and sends its beacon hits to the view buffer.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Counter;

use DateTimeZone;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\HandlesFigureHits;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;

final readonly class CounterPlugin implements HandlesFigureHits, HasFigures, Plugin, PluginHasJobs
{
    public function __construct(private SettingsReader $settings, private FiguresCache $figures) {}

    public function register(Hooks $hooks): void {}

    public function hit(FigureHit $hit): void
    {
        (new CounterStore)->record($hit, new DateTimeZone($this->settings->string('general', 'timezone')));
    }

    public function figures(FiguresQuery $query): FiguresAnswer
    {
        return (new CounterStore)->figures($query);
    }

    /** @return array<string, JobHandler> */
    public function jobs(): array
    {
        return [
            'fold-hits' => new FoldHits($this->settings),
            'prune-counts' => new PruneCounts($this->settings),
            'delete-counts' => new DeleteCounts($this->figures),
        ];
    }
}
