<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * The beat of the hourly readings: put the feeds that are due in the queue. A beat each minute stays out of the
 * history of the dashboard of the workers.
 */
#[DisableMonitoringStamp]
final readonly class RefreshDueFeeds {}
