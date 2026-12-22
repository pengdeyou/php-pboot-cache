<?php

declare(strict_types=1);

namespace PbootCache;

/**
 * **统一取结果** ✓（C16 ✓）。
 */
final class Result
{
    public string $code;
    public bool $hit;
    public mixed $value;

    public function __construct(string $code, bool $hit, mixed $value = null)
    {
        $this->code = $code;
        $this->hit = $hit;
        $this->value = $value;
    }

    /** 造结果 ✓。 */
    public static function of(string $code, bool $hit, mixed $value = null): self
    {
        return new self($code, $hit, $value);
    }
}
