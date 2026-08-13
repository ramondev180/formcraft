<?php

namespace Formcraft\Support;

use Formcraft\ObjectClass;

/**
 * Tailwind utility-class markup. No build step or plugin (e.g. @tailwindcss/forms)
 * is assumed - every class an input needs is applied directly here.
 */
class TailwindTheme implements FormTheme
{
    private const TEXT_INPUT_CLASSES = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm '
        . 'focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm';

    public function inputClasses(string $renderType, array $props): string
    {
        if ($renderType === 'groupField') {
            return '';
        }

        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            $shape = $props['type'] === 'radio' ? 'rounded-full' : 'rounded';

            return "h-4 w-4 {$shape} border-gray-300 text-indigo-600 focus:ring-indigo-500";
        }

        return self::TEXT_INPUT_CLASSES;
    }

    public function labelClasses(string $renderType, array $props): string
    {
        if ($renderType === 'groupField') {
            return 'text-base font-semibold text-gray-900';
        }

        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            return 'ml-2 text-sm text-gray-700';
        }

        return 'block text-sm font-medium text-gray-700';
    }

    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string
    {
        $isCheckLike = $renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true);
        $wrapperTag = ($props['group'] ?? false) ? 'fieldset' : 'div';

        $errorHtml = "";
        foreach ($fields->errors->all() as $error) {
            $errorHtml .= "<p class=\"mt-1 text-sm text-red-600\">{$error}</p>";
        }

        if ($isCheckLike) {
            return "<{$wrapperTag} class=\"mb-4 flex items-center\">{$fields->input}{$fields->label}{$errorHtml}</{$wrapperTag}>";
        }

        return "<{$wrapperTag} class=\"mb-4\">{$fields->label}{$fields->input}{$errorHtml}</{$wrapperTag}>";
    }
}
