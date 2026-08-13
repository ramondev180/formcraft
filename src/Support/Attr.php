<?php

namespace Formcraft\Support;

/**
 * Small helpers for building HTML attribute fragments when rendering
 * <input>/<textarea>/<select> tags in FieldStructure.
 *
 * Each helper returns a fragment starting with a leading space
 * (e.g. " required='required'"), or an empty string when there's nothing
 * to render, so call sites can just concatenate the results together.
 */
class Attr
{
    /** Render name='value' (single-quoted) if $value is truthy. */
    public static function single(string $name, $value): string
    {
        return $value ? " {$name}='{$value}'" : "";
    }

    /** Render name="value" (double-quoted) if $value is truthy. */
    public static function double(string $name, $value): string
    {
        return $value ? " {$name}=\"{$value}\"" : "";
    }

    /** Render a valueless boolean attribute (e.g. "multiple") if $condition is truthy. */
    public static function flag(string $name, $condition): string
    {
        return $condition ? " {$name}" : "";
    }

    /**
     * Render every key => value pair (e.g. from a field's custom `attr` array)
     * as `key="value"` fragments, concatenated together.
     */
    public static function all(array $attrs): string
    {
        $rendered = "";

        foreach ($attrs as $key => $value) {
            $rendered .= " {$key}=\"{$value}\"";
        }

        return $rendered;
    }
}
