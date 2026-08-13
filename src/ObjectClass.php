<?php

namespace Formcraft;

/**
 * A lightweight read-only wrapper around an associative array that gives it:
 *  - object-style property reads: $obj->key
 *  - callable-value invocation:   $obj->key($args)   (when object[key] is a closure)
 *  - string casting:              (string) $obj       (via the special "__toString" key)
 *
 * Used throughout the Form package as a convenient return type for
 * otherwise-plain arrays (rendered field info, error bags, etc.).
 */
class ObjectClass
{
    private array $object;

    public function __construct(array $object)
    {
        $this->object = $object;
    }

    /**
     * Invoke a stored value as a closure, e.g. $obj->messages().
     */
    public function __call(string $name, array $arguments)
    {
        $value = $this->object[$name] ?? null;

        return is_callable($value) ? $value($arguments) : null;
    }

    public function __get(string $name)
    {
        return $this->object[$name] ?? null;
    }

    public function __toString(): string
    {
        return $this->object['__toString'] ?? '';
    }

    /**
     * Read a property by name (alternative to magic property access).
     */
    public function get(string $key)
    {
        return $this->$key;
    }

    /**
     * Return only the given keys, as an associative array.
     */
    public function only(array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->__get($key);
        }

        return $values;
    }

    public function toArray(): array
    {
        return $this->object;
    }

    public function collections()
    {
        return collect($this->object);
    }
}
