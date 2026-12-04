<?php

declare(strict_types=1);

namespace App\Metrics;

use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * The beat of the gauges of Sentry, each minute, out of the history of the dashboard of the workers.
 */
#[DisableMonitoringStamp]
final readonly class RecordGauges {}
