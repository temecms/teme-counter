<?php

/**
 * Deletes every view the plugin has counted, when an administrator asks.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Counter;

use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

final readonly class DeleteCounts implements JobHandler
{
    public function handle(JobContext $context): void
    {
        (new CounterStore)->deleteAll();
    }
}
