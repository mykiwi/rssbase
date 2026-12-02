<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Space;

use App\AtProto\Space\SpaceProbe;
use App\AtProto\Space\SpaceSupport;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeOutages;
use App\Tests\Fake\FakeSpaces;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;

final class SpaceProbeTest extends TestCase
{
    private SpaceProbe $probe;
    private string $host;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->probe = new SpaceProbe(new MockHttpClient(new FakeAtProtoNetwork()), new ArrayAdapter());
        $this->host = (string) parse_url(FakeAtProtoNetwork::PDS, \PHP_URL_HOST);
    }

    public function testAPdsThatServesSpacesRefusesTheProbeAsAnInvalidRequest(): void
    {
        static::assertSame(SpaceSupport::Present, $this->probe->supportOf(FakeAtProtoNetwork::pds()));
    }

    public function testAPdsWithoutSpacesAsksForAToken(): void
    {
        FakeSpaces::serve(SpaceSupport::Absent);

        static::assertSame(SpaceSupport::Absent, $this->probe->supportOf(FakeAtProtoNetwork::pds()));
    }

    #[TestWith([501, 'MethodNotImplemented', SpaceSupport::Absent])]
    #[TestWith([404, 'NotFound', SpaceSupport::Absent])]
    #[TestWith([400, 'MethodNotImplemented', SpaceSupport::Absent])]
    #[TestWith([503, 'ServiceUnavailable', SpaceSupport::Unknown])]
    #[TestWith([429, 'RateLimitExceeded', SpaceSupport::Unknown])]
    public function testTheAnswerOfAnotherSoftwareTells(int $status, string $error, SpaceSupport $support): void
    {
        FakeOutages::refuseRequestsTo($this->host, $status, $error);

        static::assertSame($support, $this->probe->supportOf(FakeAtProtoNetwork::pds()));
    }

    public function testAnAnswerThatDoesNotTellIsKeptAMinuteOnly(): void
    {
        $clock = new MockClock();
        $probe = new SpaceProbe(new MockHttpClient(new FakeAtProtoNetwork()), new ArrayAdapter(clock: $clock));
        FakeOutages::makeUnreachable($this->host);
        static::assertSame(SpaceSupport::Unknown, $probe->supportOf(FakeAtProtoNetwork::pds()));

        FakeOutages::reset();
        static::assertSame(SpaceSupport::Unknown, $probe->supportOf(FakeAtProtoNetwork::pds()));

        $clock->sleep(61);
        static::assertSame(SpaceSupport::Present, $probe->supportOf(FakeAtProtoNetwork::pds()));

        FakeSpaces::serve(SpaceSupport::Absent);
        static::assertSame(SpaceSupport::Present, $probe->supportOf(FakeAtProtoNetwork::pds()));
    }
}
