<?php

declare(strict_types=1);

namespace PbootCache;

/**
 * **缓存统计** ✓（C14 ✓）。
 */
final class Counters
{
    public int $hits;
    public int $misses;
    public int $size;

    public function __construct(int $hits = 0, int $misses = 0, int $size = 0)
    {
        $this->hits = $hits;
        $this->misses = $misses;
        $this->size = $size;
    }
}
