<?php

namespace Formcraft\Support;

use Formcraft\ObjectClass;

/**
 * A rendering theme for forms built with Formcraft: controls the CSS
 * classes added to labels and inputs, and how a field's label/input/errors
 * are wrapped together into its final HTML.
 *
 * Assign one with $form->setTheme(new BootstrapTheme()), or give a
 * FormProcessor subclass a standing default by overriding its
 * defaultTheme() method. Write your own design by implementing this
 * interface (see PlainTheme for the minimal reference implementation).
 *
 * A field's own `widget` prop (set via *Field(widget: fn ($fields) => ...))
 * still wins over all of this for that one field - it bypasses the theme
 * entirely, same as before this existed.
 */
interface FormTheme
{
    /**
     * CSS class string to inject into the rendered element for a field,
     * alongside whatever the field's own "attr" prop already specifies.
     *
     * $renderType is one of "input", "textarea", "select", "groupField".
     * For $renderType === "input", $props["type"] is the HTML input type
     * ("text", "email", "checkbox", "radio", "password", "number",
     * "date", "file", ...), so themes can style checkboxes/radios
     * differently from text-like inputs.
     */
    public function inputClasses(string $renderType, array $props): string;

    /**
     * CSS class string to inject into the field's <label>/<legend>.
     */
    public function labelClasses(string $renderType, array $props): string;

    /**
     * Wrap a field's compiled label/input/errors into its final HTML.
     * $fields has ->label, ->input, and ->errors (a Collection of this
     * field's validation error message strings).
     */
    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string;
}
