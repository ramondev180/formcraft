<?php

namespace Formcraft\Support;

use Formcraft\ObjectClass;

/**
 * Bootstrap 5 markup: .form-label / .form-control / .form-select /
 * .form-check-input + .form-check-label, wrapped in .mb-3 (.form-check
 * for checkboxes/radios), with .invalid-feedback error text.
 *
 * Note: Bootstrap's .invalid-feedback only displays automatically when
 * paired with .is-invalid on the input and real client/server-side
 * validation feedback triggers - it's rendered here as .d-block instead
 * so errors always show regardless of that, since this library's
 * validation isn't wired through Bootstrap's own JS validation classes.
 */
class BootstrapTheme implements FormTheme
{
    public function inputClasses(string $renderType, array $props): string
    {
        if ($renderType === 'select') {
            return 'form-select';
        }

        if ($renderType === 'groupField') {
            return '';
        }

        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            return 'form-check-input';
        }

        return 'form-control';
    }

    public function labelClasses(string $renderType, array $props): string
    {
        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            return 'form-check-label';
        }

        return $renderType === 'groupField' ? '' : 'form-label';
    }

    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string
    {
        $isCheckLike = $renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true);
        $wrapperTag = ($props['group'] ?? false) ? 'fieldset' : 'div';
        $wrapperClass = $isCheckLike ? 'form-check mb-3' : 'mb-3';

        $errorHtml = "";
        foreach ($fields->errors->all() as $error) {
            $errorHtml .= "<div class=\"invalid-feedback d-block\">{$error}</div>";
        }

        // Bootstrap expects the <input> before the <label> for checkboxes/radios.
        $body = $isCheckLike
            ? "{$fields->input}{$fields->label}"
            : "{$fields->label}{$fields->input}";

        return "<{$wrapperTag} class=\"{$wrapperClass}\">{$body}{$errorHtml}</{$wrapperTag}>";
    }
}
