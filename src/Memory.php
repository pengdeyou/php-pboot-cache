<?php

declare(strict_types=1);

namespace PbootCache;

/**
 * **内存 provider** ✓（C01 ✓ —— **零依赖** ✓）。
 */
final class Memory
{
    /** @var array<string, array<string, mixed>> */
    private array $entries = [];
    /** @var array<int, string> */
    private array $order = [];
    /** @var array<string, int> */
    private array $hits = [];
    /** @var array<string, int> */
    private array $misses = [];
    /** @var array<string, bool> */
    private array $disabled = [];

    /** @var callable|null */
    private $serializer;
    /** @var callable|null */
    private $now;
    private int $capacity;

    /**
     * 造 provider ✓。
     *
     * @param callable|null $serializer 序列化器 ✓（可空 ✓ —— 缺省**只存原值** ✓）
     * @param callable|null $now        时钟 ✓（可空 ✓ —— 缺省走系统时钟 ✓）
     */
    public function __construct(?callable $serializer = null, ?callable $now = null, int $capacity = 0)
    {
        $this->serializer = $serializer;
        $this->now = $now;
        $this->capacity = $capacity;
    }

    /** 当前秒级时刻 ✓。 */
    private function currentTime(): int
    {
        if ($this->now !== null) {
            return (int) ($this->now)();
        }
        return time();
    }

    /** 设置**禁用标记** ✓（C17 ✓ —— 按缓存生效 ✓）。 */
    public function setDisabled(string $cacheName, bool $disabled): void
    {
        $this->disabled[$cacheName] = $disabled;
    }

    /**
     * 取值 ✓（C06/C08/C16/C17 ✓）。
     */
    public function get(string $cacheName, ?string $prefix, ?string $key): Result
    {
        if (!Rules::validateCacheName($cacheName)) {
            return Result::of(CacheCode::INVALID_CACHE_NAME, false);
        }
        $full = Rules::buildKey($prefix, $key);
        if ($full === '') {
            return Result::of(CacheCode::INVALID_KEY, false);
        }
        if (($this->disabled[$cacheName] ?? false) === true) {
            // 禁用 → **统计不增长** ✓（C17 ✓）
            return Result::of(CacheCode::OK, false);
        }
        $entry = $this->entries[$cacheName][$full] ?? null;
        if ($entry === null || $this->expired($entry)) {
            if ($entry !== null) {
                // 过期 → **删除该键** ✓（C05 ✓）
                $this->removeEntry($cacheName, $full);
            }
            $this->misses[$cacheName] = ($this->misses[$cacheName] ?? 0) + 1;
            return Result::of(CacheCode::OK, false);
        }
        $this->hits[$cacheName] = ($this->hits[$cacheName] ?? 0) + 1;
        $value = $entry['value'];
        if ($entry['has_value'] && $this->serializer !== null) {
            try {
                $value = ($this->serializer)($entry['stored'], true);
            } catch (\Throwable $ex) {
                // 解码失败 → 视为**未命中** ✓（C12 ✓）—— 不是错误 ✓
                $this->misses[$cacheName] = ($this->misses[$cacheName] ?? 0) + 1;
                return Result::of(CacheCode::OK, false);
            }
        }
        return Result::of(CacheCode::OK, true, $value);
    }

    /** 判断条目**是否过期** ✓（C05 ✓）。 */
    private function expired(array $entry): bool
    {
        $expiresAt = (int) ($entry['expires_at'] ?? 0);
        if ($expiresAt === 0) {
            return false;
        }
        return $this->currentTime() >= $expiresAt;
    }

    /** 移除条目 ✓。 */
    private function removeEntry(string $cacheName, string $full): void
    {
        unset($this->entries[$cacheName][$full]);
        foreach ($this->order as $index => $item) {
            if ($item === $cacheName . '|' . $full) {
                array_splice($this->order, $index, 1);
                break;
            }
        }
    }

    /**
     * 写值 ✓（C05/C13/C17 ✓）。
     *
     * @param int $ttl 有效期（秒 ✓）✓ —— **≤ 0 永不过期** ✓ —— **超限截断** ✓
     */
    public function put(string $cacheName, ?string $prefix, ?string $key, mixed $value, int $ttl = 0): string
    {
        if (!Rules::validateCacheName($cacheName)) {
            return CacheCode::INVALID_CACHE_NAME;
        }
        $full = Rules::buildKey($prefix, $key);
        if ($full === '') {
            return CacheCode::INVALID_KEY;
        }
        $stored = $value;
        $hasValue = true;
        if ($this->serializer !== null) {
            try {
                $stored = ($this->serializer)($value, false);
                $hasValue = $stored !== null;
            } catch (\Throwable $ex) {
                return CacheCode::SERIALIZE_FAILED;
            }
        }
        if (($this->disabled[$cacheName] ?? false) === true) {
            // 禁用 → **不写入** ✓ —— 但**不报错** ✓（C17 ✓）
            return CacheCode::OK;
        }
        $normalized = Rules::truncateTtl($ttl);
        $expiresAt = $normalized > 0 ? $this->currentTime() + $normalized : 0;
        $this->entries[$cacheName][$full] = [
            'value' => $value,
            'stored' => $stored,
            'has_value' => $hasValue,
            'expires_at' => $expiresAt,
        ];
        $marker = $cacheName . '|' . $full;
        $found = false;
        foreach ($this->order as $item) {
            if ($item === $marker) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $this->order[] = $marker;
        }
        $this->evictIfNeeded($cacheName);
        return CacheCode::OK;
    }

    /** 按**容量**淘汰 ✓（C13 ✓ —— 淘汰最旧的一条 ✓）。 */
    private function evictIfNeeded(string $cacheName): void
    {
        if ($this->capacity <= 0) {
            return;
        }
        while (count($this->entries[$cacheName] ?? []) > $this->capacity) {
            $oldest = null;
            foreach ($this->order as $item) {
                if (str_starts_with($item, $cacheName . '|')) {
                    $oldest = $item;
                    break;
                }
            }
            if ($oldest === null) {
                return;
            }
            $full = substr($oldest, strlen($cacheName) + 1);
            unset($this->entries[$cacheName][$full]);
            $this->removeEntry($cacheName, $full);
        }
    }

    /**
     * 删一个键 ✓（C09 ✓ —— **幂等** ✓ —— 不清统计 ✓）。
     */
    public function evict(string $cacheName, ?string $prefix, ?string $key): string
    {
        if (!Rules::validateCacheName($cacheName)) {
            return CacheCode::INVALID_CACHE_NAME;
        }
        $full = Rules::buildKey($prefix, $key);
        if ($full === '') {
            return CacheCode::INVALID_KEY;
        }
        if (($this->disabled[$cacheName] ?? false) === true) {
            return CacheCode::OK;
        }
        $this->removeEntry($cacheName, $full);
        return CacheCode::OK;
    }

    /**
     * 按**前缀**批量删 ✓（C11 ✓ —— **段边界** ✓ —— 不影响其它前缀 ✓）。
     *
     * @return int 删除条数 ✓
     */
    public function evictByPrefix(string $cacheName, string $prefix): int
    {
        if (!Rules::validateCacheName($cacheName)) {
            return 0;
        }
        if (($this->disabled[$cacheName] ?? false) === true || $prefix === '') {
            return 0;
        }
        $marker = $prefix . ':';
        $removed = 0;
        foreach (array_keys($this->entries[$cacheName] ?? []) as $full) {
            if (str_starts_with($full, $marker)) {
                $this->removeEntry($cacheName, $full);
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * 清整个缓存 ✓（C10 ✓ —— **幂等** ✓ —— 统计归零 ✓）。
     */
    public function clear(string $cacheName): string
    {
        if (!Rules::validateCacheName($cacheName)) {
            return CacheCode::INVALID_CACHE_NAME;
        }
        $this->entries[$cacheName] = [];
        $this->hits[$cacheName] = 0;
        $this->misses[$cacheName] = 0;
        foreach ($this->order as $index => $item) {
            if (str_starts_with($item, $cacheName . '|')) {
                array_splice($this->order, $index, 1);
            }
        }
        return CacheCode::OK;
    }

    /** 取统计 ✓（C14 ✓）。 */
    public function stats(string $cacheName): Counters
    {
        return new Counters(
            $this->hits[$cacheName] ?? 0,
            $this->misses[$cacheName] ?? 0,
            count($this->entries[$cacheName] ?? [])
        );
    }

    /**
     * 取值，**未命中则加载**并写回 ✓（C07 ✓）。
     *
     * @param callable|null $loader 加载器 ✓ —— 返回 `null` 表示**空值** ✓（C08 ✓）
     */
    public function getOrLoad(string $cacheName, ?string $prefix, ?string $key, ?callable $loader): Result
    {
        $result = $this->get($cacheName, $prefix, $key);
        if ($result->code !== CacheCode::OK) {
            return $result;
        }
        if ($result->hit) {
            // 命中 → **不调用加载器** ✓（C07 ✓）
            return $result;
        }
        if ($loader === null) {
            return $result;
        }
        try {
            $value = $loader();
        } catch (\Throwable $ex) {
            // 加载器异常 → **不写回** ✓ —— 映射为 `LOADER_FAILED` ✓（C07/C15 ✓）
            return Result::of(CacheCode::LOADER_FAILED, false);
        }
        // **空值也写回** ✓（C08 ✓ —— 防穿透 ✓）
        $this->put($cacheName, $prefix, $key, $value, 0);
        return Result::of(CacheCode::OK, true, $value);
    }
}
