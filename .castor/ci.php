<?php

namespace ci;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\http_client;
use function Castor\io;

/**
 * The repository as tangled names it: the knot prints this DID after each push.
 */
const REPOSITORY = 'did:plc:limfqbuucqmoafpeuc7diz6c';

const SPINDLE = 'spindle.tangled.network';

#[AsTask(description: 'Shows how long the steps of the last runs of a workflow took, from the API of the spindle of tangled: median, p90 and slowest, by kind of run')]
function timings(
    #[AsOption(description: 'How many finished runs to read, the newest first')]
    int $last = 20,
    #[AsOption(description: 'The workflow: ci.yml or audit.yml')]
    string $workflow = 'ci.yml',
): void {
    $runs = runs($workflow, $last);
    if ([] === $runs) {
        io()->warning("No finished run of {$workflow} on main.");

        return;
    }

    $logs = logs(array_keys($runs), $workflow);
    $durations = [];
    $paths = [];
    foreach ($runs as $id => $run) {
        $events = $logs[$id] ?? null;
        if (null === $events) {
            io()->note("No log for the run {$id}: left out.");

            continue;
        }

        $kind = kind($run, $events);
        $durations[$kind]['Whole run'][] = $run['seconds'];
        foreach (steps($events) as $step => $seconds) {
            $durations[$kind][$step][] = $seconds;
        }
        foreach ($events as $event) {
            if (1 === preg_match('/^Path to the registry: (.+)$/', rtrim((string) ($event['content'] ?? '')), $match)) {
                $paths[$kind][$match[1]] = ($paths[$kind][$match[1]] ?? 0) + 1;
            }
        }
    }

    $dates = array_column($runs, 'started');
    io()->title(\sprintf('%s: %s on main, from %s to %s', $workflow, runCount(\count($runs)), min($dates), max($dates)));
    foreach ($durations as $kind => $steps) {
        io()->section(\sprintf('%s (%s)', $kind, runCount(\count($steps['Whole run']))));
        $rows = [];
        foreach (ordered(array_keys($steps)) as $step) {
            $seconds = $steps[$step];
            sort($seconds);
            $rows[] = [$step, \count($seconds), seconds(percentile($seconds, 50)), seconds(percentile($seconds, 90)), seconds(max($seconds))];
        }
        io()->table(['Step', 'Runs', 'Median', 'p90', 'Slowest'], $rows);
        // A relay of Tailscale between the VM and the registry slows the push down.
        if (isset($paths[$kind])) {
            arsort($paths[$kind]);
            io()->writeln('Path to the registry: ' . implode(', ', array_map(
                static fn(string $path, int $count): string => \sprintf('%s (%s)', $path, runCount($count)),
                array_keys($paths[$kind]),
                $paths[$kind],
            )));
        }
    }
}

/**
 * The last finished runs of the workflow on main, a push, a schedule or a run by hand, the newest first.
 *
 * @return array<string, array{trigger: string, started: string, seconds: float, status: string}> by pipeline
 */
function runs(string $workflow, int $last): array
{
    $runs = [];
    $cursor = null;
    do {
        $page = http_client()->request('GET', 'https://' . SPINDLE . '/xrpc/org.tangled.ci.queryPipelines', ['query' => [
            'repo' => REPOSITORY,
            'limit' => 50,
            ...null === $cursor ? [] : ['cursor' => $cursor],
        ]])->toArray();

        foreach ($page['pipelines'] as $pipeline) {
            $trigger = $pipeline['trigger'];
            if (($trigger['ref'] ?? null) !== 'refs/heads/main' && !str_ends_with($trigger['$type'], '.manual')) {
                continue;
            }
            foreach ($pipeline['workflows'] as $run) {
                // A run that the spindle canceled in its queue fails without a start.
                if ($run['name'] !== $workflow || !\in_array($run['status'], ['success', 'failed'], true) || !isset($run['startedAt'])) {
                    continue;
                }
                $runs[$pipeline['id']] = [
                    'trigger' => substr($trigger['$type'], strrpos($trigger['$type'], '.') + 1),
                    'started' => new \DateTimeImmutable($run['startedAt'])->format('Y-m-d H:i'),
                    'seconds' => (float) new \DateTimeImmutable($run['finishedAt'])->format('U.u') - (float) new \DateTimeImmutable($run['startedAt'])->format('U.u'),
                    'status' => $run['status'],
                ];
            }
        }
        $cursor = $page['cursor'] ?? null;
    } while (\count($runs) < $last && null !== $cursor && [] !== $page['pipelines']);

    return \array_slice($runs, 0, $last, preserve_keys: true);
}

/**
 * The kind of a run, whose durations make sense together: its trigger, its result, and for ci.yml whether the QA ran
 * or the note of the tree spared it.
 *
 * @param array{trigger: string, status: string} $run
 * @param list<array<string, mixed>> $events
 */
function kind(array $run, array $events): string
{
    $lines = implode("\n", array_map(static fn(array $event): string => (string) ($event['content'] ?? ''), $events));
    $kind = $run['trigger'];
    $devShell = str_contains($lines, 'Dev shell ready after');
    if (str_contains($lines, 'The QA already passed on the tree of HEAD')) {
        // Before the note was read with git alone, a skipped QA got the dev shell first, then castor qa said so.
        $kind .= $devShell ? ', QA skipped in the dev shell' : ', QA skipped';
    } elseif ($devShell) {
        $kind .= ', QA run';
    }

    return 'failed' === $run['status'] ? "{$kind}, failed" : $kind;
}

/**
 * The duration of each step of a run, from the events of its start and its end, then of each part of a step that
 * ends with "Duration: <seconds> s" under the title of its section, as castor prod:deploy writes them.
 *
 * @param list<array<string, mixed>> $events
 *
 * @return array<string, float> in the order of the run, each step before its parts
 */
function steps(array $events): array
{
    $steps = [];
    $names = [];
    $starts = [];
    $title = [];
    $previous = [];
    foreach ($events as $event) {
        $step = $event['step'] ?? null;
        $content = rtrim((string) ($event['content'] ?? ''));
        if (isset($event['status'])) {
            $names[$step] = $content;
            if ('start' === $event['status']) {
                $starts[$step] = new \DateTimeImmutable($event['time']);
                // Its place before its parts, for the table.
                $steps[$content] ??= null;
            } elseif (isset($starts[$step])) {
                $steps[$content] = (float) (new \DateTimeImmutable($event['time'])->getTimestamp() - $starts[$step]->getTimestamp());
            }

            continue;
        }

        // A section of castor: its title, then a line of dashes.
        if (1 === preg_match('/^-{3,}$/', $content) && '' !== ($previous[$step] ?? '')) {
            // The same part for every run, whatever the commit its title names.
            $title[$step] = preg_replace('/\S*rssbase:\S+/', 'rssbase:<commit>', $previous[$step]);
        } elseif (1 === preg_match('/^Duration: ([0-9.]+) s$/', $content, $match) && isset($title[$step])) {
            $steps[($names[$step] ?? "step {$step}") . ' › ' . $title[$step]] = (float) $match[1];
        } elseif (1 === preg_match('/^(Dev shell|Deploy shell|Tailnet) (?:ready|joined) after ([0-9]+) s$/', $content, $match)) {
            $steps[($names[$step] ?? "step {$step}") . ' › ' . strtolower($match[1])] = (float) $match[2];
        }
        if ('' !== $content) {
            $previous[$step] = $content;
        }
    }

    return array_filter($steps, static fn(?float $seconds): bool => null !== $seconds);
}

/**
 * The events of the log of each run: the spindle streams them over a WebSocket, as a CBOR header and a CBOR body by
 * message, and closes the stream once a finished run is sent. The runs are read at once.
 *
 * @param list<string> $pipelines
 *
 * @return array<string, list<array<string, mixed>>> by pipeline
 */
function logs(array $pipelines, string $workflow): array
{
    $sockets = [];
    foreach ($pipelines as $pipeline) {
        $socket = stream_socket_client('tls://' . SPINDLE . ':443', $code, $error, 30);
        if (false === $socket) {
            continue;
        }
        $path = '/xrpc/org.tangled.ci.subscribePipelineLogs?' . http_build_query(['repo' => REPOSITORY, 'pipeline' => $pipeline, 'workflows' => $workflow]);
        fwrite($socket, "GET {$path} HTTP/1.1\r\nHost: " . SPINDLE . "\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . 'Sec-WebSocket-Key: ' . base64_encode(random_bytes(16)) . "\r\nSec-WebSocket-Version: 13\r\n\r\n");
        stream_set_blocking($socket, false);
        $sockets[$pipeline] = $socket;
    }

    $buffers = array_fill_keys(array_keys($sockets), '');
    $deadline = time() + 120;
    while ([] !== $sockets && time() < $deadline) {
        $read = array_values($sockets);
        $write = $except = null;
        if (false === stream_select($read, $write, $except, 5)) {
            break;
        }
        foreach ($read as $socket) {
            $pipeline = array_search($socket, $sockets, true);
            $chunk = fread($socket, 65536);
            if ('' === $chunk || false === $chunk) {
                if (feof($socket)) {
                    fclose($socket);
                    unset($sockets[$pipeline]);
                }

                continue;
            }
            $buffers[$pipeline] .= $chunk;
        }
    }

    $logs = [];
    foreach ($buffers as $pipeline => $buffer) {
        $start = strpos($buffer, "\r\n\r\n");
        if (false === $start || !str_starts_with($buffer, 'HTTP/1.1 101')) {
            continue;
        }
        $logs[$pipeline] = events(messages(substr($buffer, $start + 4)));
    }

    return $logs;
}

/**
 * The payloads of the messages of a WebSocket stream, as a server sends them: frames without a mask.
 *
 * @return list<string>
 */
function messages(string $stream): array
{
    $messages = [];
    $message = '';
    $offset = 0;
    while ($offset + 2 <= \strlen($stream)) {
        $opcode = \ord($stream[$offset]) & 0x0F;
        $final = (\ord($stream[$offset]) & 0x80) !== 0;
        $length = \ord($stream[$offset + 1]) & 0x7F;
        $offset += 2;
        if (126 === $length) {
            $length = unpack('n', substr($stream, $offset, 2))[1];
            $offset += 2;
        } elseif (127 === $length) {
            $length = unpack('J', substr($stream, $offset, 8))[1];
            $offset += 8;
        }
        if ($offset + $length > \strlen($stream) || 0x8 === $opcode) {
            break;
        }
        if (\in_array($opcode, [0x0, 0x1, 0x2], true)) {
            $message .= substr($stream, $offset, $length);
            if ($final) {
                $messages[] = $message;
                $message = '';
            }
        }
        $offset += $length;
    }

    return $messages;
}

/**
 * The bodies of the messages of a stream of events of AT Protocol: a CBOR header, whose "t" names the type, then a
 * CBOR body.
 *
 * @param list<string> $messages
 *
 * @return list<array<string, mixed>>
 */
function events(array $messages): array
{
    $events = [];
    foreach ($messages as $message) {
        $offset = 0;
        $header = cbor($message, $offset);
        $body = cbor($message, $offset);
        if (\is_array($header) && \in_array($header['t'] ?? null, ['#control', '#data'], true) && \is_array($body)) {
            $events[] = $body;
        }
    }

    return $events;
}

/**
 * Decodes one CBOR item (RFC 8949) from $offset, which it moves past the item: the types that the spindle sends.
 */
function cbor(string $data, int &$offset): mixed
{
    $byte = \ord($data[$offset++]);
    $major = $byte >> 5;
    $info = $byte & 0x1F;

    if (7 === $major) {
        return match ($info) {
            20 => false,
            21 => true,
            25 => (static function () use ($data, &$offset): float {
                $half = unpack('n', substr($data, $offset, 2))[1];
                $offset += 2;
                $exponent = ($half >> 10) & 0x1F;
                $mantissa = $half & 0x3FF;
                $value = 0 === $exponent ? $mantissa * 2 ** -24 : ($mantissa + 1024) * 2 ** ($exponent - 25);

                return ($half & 0x8000) !== 0 ? -$value : $value;
            })(),
            26 => (static function () use ($data, &$offset): float {
                $offset += 4;

                return unpack('G', substr($data, $offset - 4, 4))[1];
            })(),
            27 => (static function () use ($data, &$offset): float {
                $offset += 8;

                return unpack('E', substr($data, $offset - 8, 8))[1];
            })(),
            default => null,
        };
    }

    $argument = $info;
    if ($info >= 24) {
        $size = 1 << ($info - 24);
        $argument = 0;
        for ($i = 0; $i < $size; ++$i) {
            $argument = ($argument << 8) | \ord($data[$offset++]);
        }
    }

    switch ($major) {
        case 0:
            return $argument;
        case 1:
            return -1 - $argument;
        case 2:
        case 3:
            $offset += $argument;

            return substr($data, $offset - $argument, $argument);
        case 4:
            $list = [];
            for ($i = 0; $i < $argument; ++$i) {
                $list[] = cbor($data, $offset);
            }

            return $list;
        case 5:
            $map = [];
            for ($i = 0; $i < $argument; ++$i) {
                $key = cbor($data, $offset);
                $map[(string) $key] = cbor($data, $offset);
            }

            return $map;
        default:
            // A tag: its value follows.
            return cbor($data, $offset);
    }
}

/**
 * Each step followed by its parts: a part that the first runs lack comes after the others otherwise.
 *
 * @param list<string> $names
 *
 * @return list<string>
 */
function ordered(array $names): array
{
    $ordered = [];
    foreach ($names as $name) {
        if (!str_contains($name, ' › ')) {
            $ordered[] = $name;
            array_push($ordered, ...array_filter($names, static fn(string $part): bool => str_starts_with($part, "{$name} › ")));
        }
    }

    return [...$ordered, ...array_diff($names, $ordered)];
}

/**
 * @param list<float> $sorted
 */
function percentile(array $sorted, int $percent): float
{
    return $sorted[(int) max(0, ceil(\count($sorted) * $percent / 100) - 1)];
}

function runCount(int $count): string
{
    return 1 === $count ? '1 run' : "{$count} runs";
}

function seconds(float $seconds): string
{
    return $seconds >= 60 ? \sprintf('%d min %02d s', intdiv((int) round($seconds), 60), (int) round($seconds) % 60) : \sprintf('%.0f s', $seconds);
}
