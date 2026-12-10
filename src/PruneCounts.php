<?php

/**
 * Deletes daily totals that are older than the selected retention window.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Counter;

use DateTimeImmutable;
use DateTimeZone;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Settings\SettingsReader;

final readonly class PruneCounts implements JobHandler
{
    public function __construct(private SettingsReader $settings) {}

    public function handle(JobContext $context): void
    {
        $siteZone = new DateTimeZone($this->settings->string('general', 'timezone'));
        $today = new DateTimeImmutable('today', $siteZone);
        $months = match ($this->settings->string('plugin.counter', 'retention_months')) {
            'months-3' => 3,
            'months-6' => 6,
            'months-25' => 25,
            default => 13,
        };

        $month = $today->modify('first day of this month')->modify("-{$months} months");
        $day = min((int) $today->format('j'), (int) $month->format('t'));
        $cutoff = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day);

        (new CounterStore)->prune($cutoff);
    }
}
