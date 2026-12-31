<?php

declare(strict_types=1);

namespace Rasuvaeff\LinkPreview\Tests\Support;

use GuzzleHttp\Psr7\FnStream;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Rasuvaeff\PropertyTesting\Sim\Faults;

/**
 * Routes a request and every read of its body through {@see Faults}: a client
 * that streams the body reports a lost connection from the read.
 *
 * @internal
 */
final readonly class FaultyClient implements ClientInterface
{
    public function __construct(
        private ClientInterface $inner,
        private Faults $faults,
    ) {}

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $name = basename($request->getUri()->getPath());
        $response = $this->faults->around($name . '.send', fn(): ResponseInterface => $this->inner->sendRequest($request));
        $body = $response->getBody();

        return $response->withBody(FnStream::decorate($body, [
            'read' => fn(int $length): string => $this->faults->around($name . '.read', static fn(): string => $body->read($length)),
        ]));
    }
}
