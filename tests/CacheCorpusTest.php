<?php

declare(strict_types=1);

namespace PbootCache\Tests;

use PHPUnit\Framework\TestCase;
use PbootCache\CacheCode;
use PbootCache\Counters;
use PbootCache\Memory;
use PbootCache\Result;
use PbootCache\Rules;

/**
 * 缓存语料对照 ✓（C01~C20 ✓）。
 *
 * 与 Go / Java / Python / Rust 跑**同一份语料** ✓。
 */
final class CacheCorpusTest extends TestCase
{
    /** @return array<string, mixed> */
    private function corpus(): array
    {
        $raw = file_get_contents(__DIR__ . '/../testdata/cache_corpus.json');
        self::assertIsString($raw);
        $data = json_decode($raw, true);
        self::assertIsArray($data);
        return $data;
    }

    /** 逐条核对**缓存名规范** ✓（C02 ✓）。 */
    public function testCacheName(): void
    {
        foreach ($this->corpus()['cache_name_cases'] as $item) {
            self::assertSame(
                (bool) ($item['expect_valid'] ?? false),
                Rules::validateCacheName($item['cache_name'] ?? ''),
                $item['id'] . ' 缓存名合法性'
            );
        }
    }

    /** 逐条核对**租户缓存名** ✓（C03 ✓）。 */
    public function testTenantName(): void
    {
        foreach ($this->corpus()['tenant_name_cases'] as $item) {
            self::assertSame(
                $item['expect_name'] ?? '',
                Rules::formatCacheName($item['cache_name'] ?? '', $item['tenant_id'] ?? ''),
                $item['id'] . ' 租户缓存名'
            );
        }
    }

    /** 逐条核对**键组装** ✓（C04 ✓）。 */
    public function testKey(): void
    {
        foreach ($this->corpus()['key_cases'] as $item) {
            $key = Rules::buildKey($item['key_prefix'] ?? '', $item['key'] ?? '');
            if (isset($item['expect_valid'])) {
                self::assertSame(
                    (bool) $item['expect_valid'],
                    $key !== '',
                    $item['id'] . ' 键合法性'
                );
                continue;
            }
            self::assertSame($item['expect_key'] ?? '', $key, $item['id'] . ' 键');
        }
    }

    /** 逐条核对**有效期归一化** ✓（C05 ✓）。 */
    public function testTtl(): void
    {
        foreach ($this->corpus()['ttl_cases'] as $item) {
            self::assertSame(
                (int) ($item['expect_truncated_ttl'] ?? 0),
                Rules::truncateTtl((int) ($item['ttl'] ?? 0)),
                $item['id'] . ' TTL'
            );
        }
    }

    /** 逐条核对**缓存行为** ✓（C06~C13/C17/C20 ✓）。 */
    public function testBehavior(): void
    {
        foreach ($this->corpus()['behavior_cases'] as $item) {
            $id = $item['id'];
            $now = 1700000000;
            $memory = new Memory(null, static fn(): int => $now);
            switch ($item['action']) {
                case 'put_get':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'get_missing':
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'put_null_get':
                    $memory->put('j:biz', '', 'k1', null, 0);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'put_evict_get':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->evict('j:biz', '', 'k1');
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'evict_missing':
                    self::assertSame(CacheCode::OK, $memory->evict('j:biz', '', 'nope'), $id);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'put_clear_get':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->clear('j:biz');
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'clear_twice':
                    $memory->clear('j:biz');
                    $memory->clear('j:biz');
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'loader_once': {
                    $calls = 0;
                    $result = $memory->getOrLoad('j:biz', '', 'k1', function () use (&$calls) {
                        $calls++;
                        return 'v1';
                    });
                    $this->assertCalls($id, $item, $calls);
                    $this->assertResult($id, $item, $result);
                    break;
                }
                case 'loader_not_called_on_hit': {
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $calls = 0;
                    $result = $memory->getOrLoad('j:biz', '', 'k1', function () use (&$calls) {
                        $calls++;
                        return 'v2';
                    });
                    $this->assertCalls($id, $item, $calls);
                    $this->assertResult($id, $item, $result);
                    break;
                }
                case 'loader_null': {
                    $calls = 0;
                    $result = $memory->getOrLoad('j:biz', '', 'k1', function () use (&$calls) {
                        $calls++;
                        return null;
                    });
                    $this->assertCalls($id, $item, $calls);
                    $this->assertResult($id, $item, $result);
                    break;
                }
                case 'loader_error': {
                    $calls = 0;
                    $result = $memory->getOrLoad('j:biz', '', 'k1', function () use (&$calls) {
                        $calls++;
                        throw new \RuntimeException('boom');
                    });
                    $this->assertCalls($id, $item, $calls);
                    self::assertSame($item['expect_code'] ?? '', $result->code, $id . ' 错误码');
                    break;
                }
                case 'disabled_put_get':
                    $memory->setDisabled('j:biz', true);
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    $counters = $memory->stats('j:biz');
                    $this->assertCounter($id, $item, 'expect_hits', $counters->hits);
                    $this->assertCounter($id, $item, 'expect_misses', $counters->misses);
                    break;
                case 'two_caches':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $this->assertResult($id, $item, $memory->get('j:other', '', 'k1'));
                    self::assertSame(
                        (bool) ($item['expect_other_hit'] ?? false),
                        $memory->get('j:biz', '', 'k1')->hit,
                        $id . ' 另一缓存命中'
                    );
                    break;
                case 'prefix_evict':
                    $memory->put('j:biz', 'user', 'u1', 'v1', 0);
                    $memory->put('j:biz', 'menu', 'm1', 'v2', 0);
                    $memory->evictByPrefix('j:biz', 'user');
                    $this->assertResult($id, $item, $memory->get('j:biz', 'user', 'u1'));
                    self::assertSame(
                        (bool) ($item['expect_other_hit'] ?? false),
                        $memory->get('j:biz', 'menu', 'm1')->hit,
                        $id . ' 其它前缀命中'
                    );
                    break;
                case 'prefix_boundary_evict':
                    $memory->put('j:biz', 'user', 'u1', 'v1', 0);
                    $memory->put('j:biz', 'username', 'u1', 'v2', 0);
                    $memory->evictByPrefix('j:biz', 'user');
                    $this->assertResult($id, $item, $memory->get('j:biz', 'user', 'u1'));
                    self::assertSame(
                        (bool) ($item['expect_other_hit'] ?? false),
                        $memory->get('j:biz', 'username', 'u1')->hit,
                        $id . ' 边界前缀命中'
                    );
                    break;
                case 'object_roundtrip':
                    $serializer = static function (mixed $value, bool $decode) {
                        if ($decode) {
                            return json_decode((string) $value, true);
                        }
                        return $value === null ? null : json_encode($value);
                    };
                    $memory = new Memory($serializer, static fn(): int => $now);
                    $memory->put('j:biz', '', 'k1', ['v' => 'v1'], 0);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    break;
                case 'stats_no_value':
                    // **统计里不出现值本身** ✓（C19 ✓ —— 只给计数 ✓）
                    $memory->put('j:biz', '', 'k1', 'secret-value', 0);
                    $memory->get('j:biz', '', 'k1');
                    $rendered = json_encode($memory->stats('j:biz'));
                    self::assertStringNotContainsString('secret-value', (string) $rendered, $id);
                    break;
                case 'capacity_evict':
                    $memory = new Memory(null, static fn(): int => $now, 1);
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->put('j:biz', '', 'k2', 'v2', 0);
                    $this->assertResult($id, $item, $memory->get('j:biz', '', 'k1'));
                    $this->assertCounter($id, $item, 'expect_size', $memory->stats('j:biz')->size);
                    break;
                default:
                    self::fail($id . ' 未知 action：' . $item['action']);
            }
        }
    }

    /** 断言加载次数 ✓。 */
    private function assertCalls(string $id, array $item, int $calls): void
    {
        if (isset($item['expect_loader_calls'])) {
            self::assertSame((int) $item['expect_loader_calls'], $calls, $id . ' 加载次数');
        }
    }

    /** 断言统计字段 ✓。 */
    private function assertCounter(string $id, array $item, string $field, int $actual): void
    {
        if (isset($item[$field])) {
            self::assertSame((int) $item[$field], $actual, $id . ' ' . $field);
        }
    }

    /** 断言取结果 ✓。 */
    private function assertResult(string $id, array $item, Result $result): void
    {
        if (isset($item['expect_hit'])) {
            self::assertSame((bool) $item['expect_hit'], $result->hit, $id . ' 命中');
        }
        if (!empty($item['expect_value_null'])) {
            self::assertNull($result->value, $id . ' 值应为 null');
        }
        if (isset($item['expect_value'])) {
            self::assertSame($item['expect_value'], (string) $result->value, $id . ' 值');
        }
        if (isset($item['expect_value_field'])) {
            self::assertIsArray($result->value, $id . ' 值不是对象');
            self::assertSame(
                $item['expect_value_field_value'] ?? '',
                (string) ($result->value[$item['expect_value_field']] ?? ''),
                $id . ' 字段 ' . $item['expect_value_field']
            );
        }
    }

    /** 逐条核对**统计** ✓（C14/C18 ✓）。 */
    public function testStats(): void
    {
        foreach ($this->corpus()['stats_cases'] as $item) {
            $id = $item['id'];
            $now = 1700000000;
            $memory = new Memory(null, static fn(): int => $now);
            switch ($item['action']) {
                case 'hits_only':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->get('j:biz', '', 'k1');
                    $memory->get('j:biz', '', 'k1');
                    break;
                case 'mixed':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->get('j:biz', '', 'k1');
                    $memory->get('j:biz', '', 'missing');
                    break;
                case 'evict_keeps_stats':
                    $memory->put('j:biz', '', 'k1', 'v1', 0);
                    $memory->get('j:biz', '', 'k1');
                    $memory->evict('j:biz', '', 'k1');
                    break;
                default:
                    self::fail($id . ' 未知 action');
            }
            $counters = $memory->stats('j:biz');
            $this->assertCounter($id, $item, 'expect_hits', $counters->hits);
            $this->assertCounter($id, $item, 'expect_misses', $counters->misses);
            $this->assertCounter($id, $item, 'expect_size', $counters->size);
        }
    }

    /** 核对**默认值与错误码** ✓（C01/C02/C04/C05/C13/C14/C15/C16 ✓）。 */
    public function testDefaults(): void
    {
        $def = $this->corpus()['defaults_case'];
        self::assertSame((int) $def['max_ttl_seconds'], Rules::MAX_TTL);
        self::assertSame((int) $def['max_key_length'], Rules::MAX_KEY_LENGTH);
        self::assertSame((int) $def['max_cache_name_length'], Rules::MAX_CACHE_NAME_LENGTH);
        self::assertSame($def['default_cache_name'], Rules::DEFAULT_CACHE_NAME);
        self::assertSame(count($def['expect_codes']), count(CacheCode::CODES));
        foreach ($def['expect_codes'] as $code) {
            self::assertContains($code, CacheCode::CODES);
        }
    }
}
