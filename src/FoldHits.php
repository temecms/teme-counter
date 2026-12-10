<?php

/**
 * Folds completed UTC minutes into days on the site's clock.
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

final readonly class FoldHits implements JobHandler
{
    public function __construct(private SettingsReader $settings) {}

    public function handle(JobContext $context): void
    {
        $siteZone = new DateTimeZone($this->settings->string('general', 'timezone'));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        (new CounterStore)->fold($now, $siteZone);
    }
}
