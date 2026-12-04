<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Metrics\RecordGauges;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * A beat each minute, and the gauges of Sentry each minute (App\Metrics\RecordGauges). The schedule keeps no state: the next reading of each feed is in the database, and a worker that
 * starts again misses nothing.
 */
#[AsSchedule]
final class FeedSchedule implements ScheduleProviderInterface
{
    #[\Override]
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(
            RecurringMessage::every('1 minute', new RefreshDueFeeds()),
            RecurringMessage::every('1 minute', new RecordGauges()),
        );
    }
}
