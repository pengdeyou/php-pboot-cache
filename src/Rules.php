<?php

declare(strict_types=1);

namespace PbootCache;

/**
 * 缓存的**纯规则函数** ✓ —— 五语言必须逐字一致 ✓。
 */
final class Rules
{
    /** 默认缓存名 ✓（C02 ✓ —— 与 `kernel-cache` 的 `j:biz` 一致 ✓）。 */
    public const DEFAULT_CACHE_NAME = 'j:biz';
    /** 缓存名最长长度 ✓（C02 ✓）。 */
    public const MAX_CACHE_NAME_LENGTH = 128;
    /** 完整键最长长度 ✓（C04 ✓）。 */
    public const MAX_KEY_LENGTH = 512;
    /** 最长有效期（秒 ✓）✓（C05 ✓ —— 30 天 ✓）。 */
    public const MAX_TTL = 2592000;

    /**
     * 校验**缓存名** ✓（C02 ✓）。
     *
     * 规则 ✓：非空 ✓ —— **必须含冒号** ✓ —— 允许 `[A-Za-z0-9_:.-]` ✓ ——
     * **不允许空格** ✓ —— 长度 ≤ 128 ✓ —— 大小写**敏感** ✓。
     */
    public static function validateCacheName(?string $name): bool
    {
        if ($name === null || $name === '' || strlen($name) > self::MAX_CACHE_NAME_LENGTH) {
            return false;
        }
        if (!str_contains($name, ':')) {
            return false;
        }
        return preg_match('/^[A-Za-z0-9_:.-]+$/', $name) === 1;
    }

    /**
     * 造**租户模式下的缓存名** ✓（C03 ✓ —— 与 `kernel-cache` 的 `formatCacheName` 一致 ✓）。
     *
     * @param string|null $tenantId 租户 ID ✓（**为空则不加前缀** ✓）
     */
    public static function formatCacheName(string $name, ?string $tenantId): string
    {
        if ($tenantId === null || $tenantId === '') {
            return $name;
        }
        return $tenantId . ':' . $name;
    }

    /**
     * 造**完整键** ✓（C04 ✓）。
     *
     * @param string|null $prefix 键前缀 ✓（**为空则不加前导冒号** ✓）
     * @param string|null $key    键 ✓（**首尾空白裁掉** ✓ —— **为空非法** ✓）
     *
     * @return string 完整键 ✓ —— 非法返回**空串** ✓
     */
    public static function buildKey(?string $prefix, ?string $key): string
    {
        if ($key === null) {
            return '';
        }
        $trimmed = trim($key);
        if ($trimmed === '') {
            return '';
        }
        $full = $trimmed;
        if ($prefix !== null && $prefix !== '') {
            $full = $prefix . ':' . $trimmed;
        }
        if (strlen($full) > self::MAX_KEY_LENGTH) {
            return '';
        }
        return $full;
    }

    /**
     * 归一化**有效期** ✓（C05 ✓）。
     *
     * 规则 ✓：TTL **≤ 0** → **永不过期**（返回 0 ✓）—— 不是报错 ✓ ——
     * **超上限** → **截断**到上限 ✓ —— 不是报错 ✓。
     */
    public static function truncateTtl(int $ttl): int
    {
        if ($ttl <= 0) {
            return 0;
        }
        if ($ttl > self::MAX_TTL) {
            return self::MAX_TTL;
        }
        return $ttl;
    }
}
