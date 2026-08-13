<?php

namespace Formcraft\Support;

use Formcraft\ObjectClass;

/**
 * No CSS framework - this is the library's original markup (a plain
 * div/fieldset wrapper, red inline-styled <p> error text, no injected
 * classes). Used automatically whenever no theme has been set.
 */
class PlainTheme implements FormTheme
{
    public function inputClasses(string $renderType, array $props): string
    {
        return "";
    }

    public function labelClasses(string $renderType, array $props): string
    {
        return "";
    }

    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string
    {
        $wrapper = ($props['group'] ?? false) ? 'fieldset' : 'div';

        $errorHtml = "";
        foreach ($fields->errors->all() as $error) {
            $errorHtml .= "<p style='color:red'>{$error}</p>";
        }

        return "<{$wrapper}>{$fields->label} \n {$fields->input}\n {$errorHtml}\n</{$wrapper}>";
    }
}
