<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\Analysis\QueueMissingAnalyses;
use App\Metrics\RecordGauges;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * A beat each minute, and the gauges of Sentry each minute (App\Metrics\RecordGauges). The schedule keeps no state: the next reading of each feed is in the database, and a worker that
 * starts again misses no reading. Each hour, on the half hour, the catch-up of the analyses of the articles
 * (App\Article\Analysis\QueueMissingAnalyses): from the half hour rather than from the start of the worker, which
 * starts again each hour in production. A worker that stops across the half hour skips that catch-up, and the next
 * one looks at the same 48 hours.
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
            RecurringMessage::every('1 hour', new QueueMissingAnalyses(), from: '00:30'),
        );
    }
}
