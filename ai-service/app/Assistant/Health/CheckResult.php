<?php

namespace App\Assistant\Health;

/**
 * One line of the health report.
 */
final class CheckResult
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const SKIP = 'skip';

    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly string $detail = '',
    ) {}

    public static function ok(string $name, string $detail = ''): self
    {
        return new self($name, self::OK, $detail);
    }

    public static function warn(string $name, string $detail): self
    {
        return new self($name, self::WARN, $detail);
    }

    public static function fail(string $name, string $detail): self
    {
        return new self($name, self::FAIL, $detail);
    }

    public static function skip(string $name, string $detail): self
    {
        return new self($name, self::SKIP, $detail);
    }

    public function toArray(): array
    {
        return ['check' => $this->name, 'status' => $this->status, 'detail' => $this->detail];
    }
}
