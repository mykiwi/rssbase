<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Sentry\Event;
use Sentry\EventType;
use Sentry\Logs\Log;
use Sentry\Metrics\Types\CounterMetric;
use Sentry\Metrics\Types\DistributionMetric;
use Sentry\Metrics\Types\GaugeMetric;
use Sentry\Metrics\Types\Metric;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * The transport of Sentry in the tests (config/packages/sentry.yaml): it keeps the events, the transactions, the
 * entries of the logs and the metrics apart instead of sending them. Its state is static, like the fake network, as
 * the kernel restarts between the requests of a test.
 */
// A reader for each kind of what the SDK sends.
// @mago-expect lint:too-many-methods
final class FakeSentryTransport implements TransportInterface
{
    /** @var list<Event> */
    private static array $events = [];

    /** @var list<Event> */
    private static array $transactions = [];

    /** @var list<Log> */
    private static array $logs = [];

    /** @var list<Metric> */
    private static array $metrics = [];

    /**
     * Also empties the buffers of the logs and of the metrics of the SDK, which are static: what a test never sent
     * would arrive in the next test.
     */
    public static function reset(): void
    {
        \Sentry\logger()->flush();
        \Sentry\traceMetrics()->flush();
        self::$events = [];
        self::$transactions = [];
        self::$logs = [];
        self::$metrics = [];
    }

    /**
     * @return list<Event> the events sent since the last reset, in order, without the transactions, the logs and the
     *                     metrics
     */
    public static function events(): array
    {
        return self::$events;
    }

    /**
     * @return list<Event> the transactions sent since the last reset, in order
     */
    public static function transactions(): array
    {
        return self::$transactions;
    }

    /**
     * @return list<Log> the entries of the logs sent since the last reset, in order
     */
    public static function logs(): array
    {
        return self::$logs;
    }

    /**
     * @return list<string> the messages of the entries of the logs sent since the last reset, in order
     */
    public static function logMessages(): array
    {
        return array_map(static fn(Log $log): string => $log->getBody(), self::$logs);
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return int|float the sum of the counter sent since the last reset, over its samples that carry these attributes
     */
    public static function counter(string $name, array $attributes = []): int|float
    {
        return array_sum(array_map(
            static fn(Metric $metric): mixed => $metric->getValue(),
            self::samples(CounterMetric::TYPE, $name, $attributes),
        ));
    }

    /**
     * @return list<mixed> the values of the distribution sent since the last reset, in order
     */
    public static function distribution(string $name): array
    {
        return array_values(array_map(
            static fn(Metric $metric): mixed => $metric->getValue(),
            self::samples(DistributionMetric::TYPE, $name, []),
        ));
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return int|float|null the last value of the gauge sent since the last reset with these attributes
     */
    public static function gauge(string $name, array $attributes = []): int|float|null
    {
        $samples = self::samples(GaugeMetric::TYPE, $name, $attributes);
        $value = [] === $samples ? null : $samples[array_key_last($samples)]->getValue();

        return \is_int($value) || \is_float($value) ? $value : null;
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return list<Metric>
     */
    private static function samples(string $type, string $name, array $attributes): array
    {
        return array_values(array_filter(self::$metrics, static function (Metric $metric) use (
            $type,
            $name,
            $attributes,
        ): bool {
            if ($type !== $metric->getType() || $name !== $metric->getName()) {
                return false;
            }

            foreach ($attributes as $key => $value) {
                if ($value !== $metric->getAttributes()->get($key)?->getValue()) {
                    return false;
                }
            }

            return true;
        }));
    }

    #[\Override]
    public function send(Event $event): Result
    {
        match ($event->getType()) {
            EventType::logs() => array_push(self::$logs, ...array_values($event->getLogs())),
            EventType::metrics() => array_push(self::$metrics, ...array_values($event->getMetrics())),
            EventType::transaction() => self::$transactions[] = $event,
            default => self::$events[] = $event,
        };

        return new Result(ResultStatus::success(), $event);
    }

    #[\Override]
    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }
}
