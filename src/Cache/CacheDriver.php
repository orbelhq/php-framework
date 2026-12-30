<?php

declare(strict_types=1);

namespace Orbel\Cache;

/**
 * It never throws: when it fails it holds nothing, and says so in the logs (R5).
 *
 * @internal
 */
interface CacheDriver
{
    /** @return ?string null when it holds nothing by this name */
    public function read(string $name): ?string;

    public function write(string $name, string $text, int $seconds): void;

    public function remove(string $name): void;

    /** @return ?bool false while another request reads the value of this name, null when it fails */
    public function takeTurn(string $name, int $seconds): ?bool;

    public function endTurn(string $name): void;
}
