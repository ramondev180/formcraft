<?php

namespace Formcraft;

use Formcraft\Support\FormTheme;
use Formcraft\Support\PlainTheme;
use Formcraft\ObjectClass;

/**
 * A single configured form field (input, textarea, select, or group),
 * produced by FormFields::createField(). Knows how to validate itself,
 * render itself to HTML, and expose itself as a compiled ObjectClass
 * (label / input / errors / validate).
 *
 * This was previously an anonymous class defined inline inside
 * FormFields::createField(); it's pulled out here so it can be
 * type-hinted, documented, and debugged like any other class.
 */
class Field extends FieldStructure
{
    public array $props;
    public string $type;

    /** Set only when the field was validated; kept public for parity with the original API. */
    public $validate = null;

    public function __construct(array $props, string $type)
    {
        $this->props = $props;
        $this->type = $type;
    }

    /**
     * Update a single prop after the field was built (used by
     * LaravelFormTemplate::changeProps()). Group fields' own child
     * fields ("fields") are intentionally left alone here.
     */
    public function changeProps(string $key, $value): void
    {
        if ($key !== "fields") {
            $this->props[$key] = $value;
        }
    }

    /**
     * Render this field to its HTML template (or, with $returnCompile,
     * return the compiled ObjectClass instead of a string).
     */
    public function toTemplate($name, $infos, bool $returnCompile = false)
    {
        $widget = $this->props["widget"] ?? null;
        $theme = $infos['theme'] ?? new PlainTheme();

        // requiredIf(inputData) => bool overrides the static "required" prop
        // for this render, so both the HTML `required` attribute and the
        // Laravel validation rule reflect the current submission's state.
        if (is_callable($this->props['requiredIf'] ?? null)) {
            $this->props['required'] = (bool) ($this->props['requiredIf'])($infos['inputData'] ?? []);
        }

        // Inject the active theme's CSS classes alongside whatever the field's
        // own "attr"/"labelAttr" props already specify (that explicit class,
        // if any, is kept and the theme's class is appended after it).
        $themeInputClass = $theme->inputClasses($this->type, $this->props);
        if ($themeInputClass !== "") {
            $this->props['attr']['class'] = trim(($this->props['attr']['class'] ?? '') . ' ' . $themeInputClass);
        }

        $themeLabelClass = $theme->labelClasses($this->type, $this->props);
        if ($themeLabelClass !== "") {
            $this->props['labelAttr']['class'] = trim(($this->props['labelAttr']['class'] ?? '') . ' ' . $themeLabelClass);
        }

        if ($this->props["showLabel"] ?? false) {
            $label = ($this->props["group"] ?? false)
                ? $this->legend($name, $this->props, $infos)
                : $this->label($name, $this->props, $infos);
        } else {
            $label = "";
        }

        $errors = collect([]);
        $validate = null;

        if ($infos["validateData"] ?? false) {
            $validate = $this->validateField($name, $this->props, $infos);
            $errors = collect($validate->messages()->all());
        }

        // Fall back to the field's initial value when no explicit value was set,
        // and from there to a static or callable "default" when there's still
        // nothing to show.
        if (($this->props['value'] ?? "") === "") {
            $initialValues = $infos['initialValues'];
            $initialValue = $initialValues[$name] ?? "";

            $initialValue = $initialValue instanceof \UnitEnum
                ? $initialValue->value
                : $initialValue;

            if (($initialValue === "" || $initialValue === null) && array_key_exists('default', $this->props) && $this->props['default'] !== null) {
                $initialValue = is_callable($this->props['default'])
                    ? ($this->props['default'])()
                    : $this->props['default'];
            }

            $this->props['value'] = $initialValue;
        }

        $renderMethod = $this->type;
        $input = $this->$renderMethod($name, $this->props, $infos);

        $fields = new ObjectClass([
            "label" => $label,
            "input" => $input,
            "errors" => $errors,
            "validate" => $validate,
            "validateData" => $infos["validateData"] ?? false,
        ]);

        if ($returnCompile) {
            return $fields;
        }

        if ($widget) {
            return $widget($fields);
        }

        return $theme->render($name, $fields, $this->props, $this->type);
    }

    /**
     * Compile this field and expose it as an ObjectClass (with a working
     * __toString so it can still be echoed directly like a string).
     */
    public function getObject($name, $infos): ObjectClass
    {
        $compiled = $this->toTemplate($name, $infos, true);

        return new ObjectClass([
            "label" => $compiled->label,
            "input" => $compiled->input,
            "errors" => $compiled->errors,
            "validate" => $compiled->validate ?? null,
            "validateData" => $compiled->validateData ?? null,
            "__toString" => $this->toTemplate($name, $infos),
        ]);
    }
}
