<?php

/**
 * Deletes every view and visitor the plugin has counted, when an
 * administrator asks, and has Teme drop the numbers it kept of them.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Counter;

use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

final readonly class DeleteCounts implements JobHandler
{
    public function __construct(private FiguresCache $figures) {}

    public function handle(JobContext $context): void
    {
        (new CounterStore)->deleteAll();
        // After its own, so Teme can't be told the old numbers again.
        $this->figures->clear();
    }
}
