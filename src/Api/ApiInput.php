<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

final class ApiInput
{
    /**
     * @param array<string, mixed> $values
     */
    private function __construct(private array $values)
    {
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function raw(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function text(string $key, string $default = ''): string
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return $default;
        }
        return trim((string) $this->values[$key]);
    }

    public function string(string $key, string $default = ''): string
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return $default;
        }
        return (string) $this->values[$key];
    }

    public function int(string $key, int $default = 0): int
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return $default;
        }
        return intval($this->values[$key]);
    }

    public function float(string $key, float $default = 0.0): float
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return $default;
        }
        return (float) $this->values[$key];
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return $default;
        }
        $value = $this->values[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed ?? trim((string) $value) !== '';
    }

    /**
     * @return list<int>
     */
    public function ids(string $key): array
    {
        if (!isset($this->values[$key])) {
            return [];
        }
        $raw = $this->values[$key];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $id = intval($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * @return array<string, mixed>
     */
    public function array(string $key): array
    {
        $value = $this->values[$key] ?? null;
        return is_array($value) ? $value : [];
    }

    public function present(string $key): bool
    {
        if (!$this->has($key) || is_array($this->values[$key]) || is_object($this->values[$key])) {
            return false;
        }
        return trim((string) $this->values[$key]) !== '';
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function pagination(int $defaultLimit = 20, int $maxLimit = 100): array
    {
        $page = max(1, $this->int('page', 1));
        $limit = $this->int('limit', $defaultLimit);
        if ($limit < 1) {
            $limit = $defaultLimit;
        }
        if ($limit > $maxLimit) {
            $limit = $maxLimit;
        }
        return [$page, $limit, ($page - 1) * $limit];
    }
}
