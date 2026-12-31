<?php

declare(strict_types=1);

namespace Rasuvaeff\LinkPreview\Tests\Support;

use Psr\SimpleCache\CacheInterface;
use Rasuvaeff\PropertyTesting\Sim\Faults;

/**
 * Routes every cache call through {@see Faults}.
 *
 * @internal
 */
final readonly class FaultyCache implements CacheInterface
{
    public function __construct(
        private CacheInterface $inner,
        private Faults $faults,
    ) {}

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->faults->around('cache.get', fn(): mixed => $this->inner->get($key, $default));
    }

    #[\Override]
    public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
    {
        return $this->faults->around('cache.set', fn(): bool => $this->inner->set($key, $value, $ttl));
    }

    #[\Override]
    public function delete(string $key): bool
    {
        return $this->faults->around('cache.delete', fn(): bool => $this->inner->delete($key));
    }

    #[\Override]
    public function clear(): bool
    {
        return $this->faults->around('cache.clear', fn(): bool => $this->inner->clear());
    }

    #[\Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        return $this->faults->around('cache.getMultiple', fn(): iterable => $this->inner->getMultiple($keys, $default));
    }

    /** @param iterable<string, mixed> $values */
    #[\Override]
    public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
    {
        return $this->faults->around('cache.setMultiple', fn(): bool => $this->inner->setMultiple($values, $ttl));
    }

    #[\Override]
    public function deleteMultiple(iterable $keys): bool
    {
        return $this->faults->around('cache.deleteMultiple', fn(): bool => $this->inner->deleteMultiple($keys));
    }

    #[\Override]
    public function has(string $key): bool
    {
        return $this->faults->around('cache.has', fn(): bool => $this->inner->has($key));
    }
}
