<?php

declare(strict_types=1);

namespace PbootCache;

/**
 * 缓存的**统一错误码** ✓（C15 ✓）。
 *
 * 业务层只认这套码 ✓ —— 字符串值**跨语言完全一致** ✓（大写下划线 ✓）。
 */
final class CacheCode
{
    /** 通过 ✓（C15/C16 ✓）。 */
    public const OK = 'OK';
    /** 缓存名非法 ✓（C02/C15 ✓）。 */
    public const INVALID_CACHE_NAME = 'INVALID_CACHE_NAME';
    /** 键非法 ✓（C04/C15 ✓）。 */
    public const INVALID_KEY = 'INVALID_KEY';
    /** TTL 非法 ✓（C15 ✓ —— 实际超限**截断** ✓ 不产生此码 ✓）。 */
    public const INVALID_TTL = 'INVALID_TTL';
    /** 加载器失败 ✓（C07/C15 ✓）。 */
    public const LOADER_FAILED = 'LOADER_FAILED';
    /** 序列化失败 ✓（C12/C15 ✓）。 */
    public const SERIALIZE_FAILED = 'SERIALIZE_FAILED';
    /** 缓存不可用 ✓（C15 ✓ —— **网络类一律这里** ✓）。 */
    public const UNAVAILABLE = 'UNAVAILABLE';

    /** 全部统一错误码 ✓（C15 ✓ —— 集合跨语言一致 ✓）。 */
    public const CODES = [
        self::OK,
        self::INVALID_CACHE_NAME,
        self::INVALID_KEY,
        self::INVALID_TTL,
        self::LOADER_FAILED,
        self::SERIALIZE_FAILED,
        self::UNAVAILABLE,
    ];
}
