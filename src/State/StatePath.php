<?php

namespace Doppar\Ripple\State;

final class StatePath
{
    /**
     * Determine whether the path points inside a property.
     *
     * @param string $path
     * @return bool
     */
    public static function isNested(string $path): bool
    {
        return str_contains($path, '.');
    }

    /**
     * Get the property a path starts with.
     *
     * @param string $path
     * @return string
     */
    public static function root(string $path): string
    {
        return explode('.', $path, 2)[0];
    }

    /**
     * Get the part of a path inside its property.
     *
     * @param string $path
     * @return string
     */
    public static function inside(string $path): string
    {
        return explode('.', $path, 2)[1] ?? '';
    }

    /**
     * Get the path of the array that holds the last key.
     *
     * @param string $path
     * @return string
     */
    public static function parent(string $path): string
    {
        return self::isNested($path) ? substr($path, 0, (int) strrpos($path, '.')) : '';
    }

    /**
     * Get the last key of a path.
     *
     * @param string $path
     * @return string
     */
    public static function key(string $path): string
    {
        return self::isNested($path) ? substr($path, (int) strrpos($path, '.') + 1) : $path;
    }

    /**
     * Determine whether one path holds the other.
     *
     * @param string $outer
     * @param string $inner
     * @return bool
     */
    public static function contains(string $outer, string $inner): bool
    {
        return str_starts_with($inner, $outer . '.');
    }

    /**
     * Determine whether the array has a value at the path.
     *
     * @param array<array-key, mixed> $data
     * @param string $path
     * @return bool
     */
    public static function has(array $data, string $path): bool
    {
        foreach (explode('.', $path) as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                return false;
            }
            $data = $data[$key];
        }

        return true;
    }

    /**
     * Get the value at the path, or null when there is none.
     *
     * @param array<array-key, mixed> $data
     * @param string $path
     * @return mixed
     */
    public static function get(array $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    /**
     * Get a copy of the array with the value written at the path.
     *
     * @param array<array-key, mixed> $data
     * @param string $path
     * @param mixed $value
     * @return array<array-key, mixed>
     */
    public static function set(array $data, string $path, mixed $value): array
    {
        $key = self::root($path);

        if ($key === '') {
            throw new \InvalidArgumentException('A nested path cannot have an empty key.');
        }

        if (! self::isNested($path)) {
            $data[$key] = $value;

            return $data;
        }

        $inner = $data[$key] ?? [];

        if (! is_array($inner)) {
            throw new \InvalidArgumentException("The value at [{$key}] is not an array.");
        }

        $data[$key] = self::set($inner, self::inside($path), $value);

        return $data;
    }
}
