<?php

namespace Formcraft\Support;

use Formcraft\ObjectClass;

/**
 * Example custom theme - a "floating card" style with no CSS framework
 * dependency, just its own inline-ish class names you'd define in your
 * own stylesheet. Copy this file and change whatever you like; it only
 * needs to satisfy the three FormTheme methods below.
 */
class CardTheme implements FormTheme
{
    /**
     * CSS class(es) added to the actual <input>/<textarea>/<select>.
     *
     * $renderType is one of: "input", "textarea", "select", "groupField".
     * For "input", $props["type"] tells you the HTML input type
     * ("text", "email", "checkbox", "radio", "password", "number",
     * "date", "file", ...) so you can style checkboxes differently
     * from text inputs, etc.
     */
    public function inputClasses(string $renderType, array $props): string
    {
        if ($renderType === 'groupField') {
            return '';
        }

        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            return 'card-check';
        }

        return 'card-input';
    }

    /**
     * CSS class(es) added to the <label>/<legend>.
     */
    public function labelClasses(string $renderType, array $props): string
    {
        return $renderType === 'groupField' ? 'card-legend' : 'card-label';
    }

    /**
     * How a field's compiled label/input/errors get wrapped into the
     * final HTML. $fields->label / ->input are already-rendered HTML
     * strings (with the classes above baked in); $fields->errors is a
     * Collection of this field's validation error messages.
     */
    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string
    {
        $wrapperTag = ($props['group'] ?? false) ? 'fieldset' : 'div';
        $hasError = $fields->errors->isNotEmpty();

        $errorHtml = "";
        foreach ($fields->errors->all() as $error) {
            $errorHtml .= "<span class=\"card-error\">{$error}</span>";
        }

        $stateClass = $hasError ? 'card-field card-field--invalid' : 'card-field';

        return "<{$wrapperTag} class=\"{$stateClass}\">
            {$fields->label}
            {$fields->input}
            {$errorHtml}
        </{$wrapperTag}>";
    }
}
