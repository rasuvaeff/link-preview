<?php

declare(strict_types=1);

namespace Rasuvaeff\LinkPreview\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Rasuvaeff\LinkPreview\CachedPreviewProvider;
use Rasuvaeff\LinkPreview\Fetch\Fetcher;
use Rasuvaeff\LinkPreview\PageInfo;
use Rasuvaeff\LinkPreview\PreviewFailureReason;
use Rasuvaeff\LinkPreview\PreviewProvider;
use Rasuvaeff\LinkPreview\Tests\Support\ArrayCache;
use Rasuvaeff\LinkPreview\Tests\Support\CountingPreviewer;
use Rasuvaeff\LinkPreview\Tests\Support\FaultyCache;
use Rasuvaeff\LinkPreview\Tests\Support\FaultyClient;
use Rasuvaeff\LinkPreview\Tests\Support\Http;
use Rasuvaeff\LinkPreview\Tests\Support\TransportFailure;
use Rasuvaeff\PropertyTesting\Sim\Faults;
use Rasuvaeff\PropertyTesting\Sim\FaultSweep;
use Rasuvaeff\PropertyTesting\Sim\SimulationViolation;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

/**
 * Fails every request, body read and cache call in turn, alone and in pairs.
 */
#[Test]
#[Covers(Fetcher::class)]
#[Covers(PreviewProvider::class)]
#[Covers(CachedPreviewProvider::class)]
final class FaultSweepTest
{
    public function onlyALostPageLosesThePreview(): void
    {
        $sweep = new FaultSweep(
            failures: ['connection' => static fn(string $operation): \Throwable => str_ends_with($operation, '.send')
                ? new TransportFailure($operation)
                : new \RuntimeException($operation)],
            depth: 2,
        );

        $report = $sweep->run(static function (Faults $faults): void {
            $result = self::provider($faults)->preview(url: 'https://example.com/page');
            $pageLost = preg_grep('/^page\./', $faults->fired()) !== [];

            if ($pageLost && $result->error()?->reason !== PreviewFailureReason::Network) {
                throw new SimulationViolation('a lost page is not a network failure');
            }

            if (!$pageLost && !$result->isOk()) {
                throw new SimulationViolation('the page was read and there is no preview');
            }
        });

        Assert::same($report->operations, ['page.send', 'page.read', 'oembed.send', 'oembed.read']);
    }

    public function aCacheFailureCostsARequestAndNotThePreview(): void
    {
        $report = (new FaultSweep(depth: 2))->run(static function (Faults $faults): void {
            $previewer = new CachedPreviewProvider(new CountingPreviewer(new PageInfo(url: 'https://example.com/page')), new FaultyCache(new ArrayCache(), $faults));

            foreach ([1, 2] as $call) {
                if (!$previewer->preview(url: 'https://example.com/page')->isOk()) {
                    throw new SimulationViolation(\sprintf('call %d has no preview', $call));
                }
            }
        });

        Assert::same($report->operations, ['cache.get', 'cache.set']);
    }

    private static function provider(Faults $faults): PreviewProvider
    {
        $client = Http::client([
            'https://example.com/page' => Http::html('<head><title>Page</title><link rel="alternate" type="application/json+oembed" href="/oembed"></head>'),
            'https://example.com/oembed' => new Response(200, ['Content-Type' => 'application/json'], '{"type":"rich","title":"oEmbed"}'),
        ]);

        return new PreviewProvider(fetcher: new Fetcher(client: new FaultyClient($client, $faults), requestFactory: new HttpFactory()));
    }
}
