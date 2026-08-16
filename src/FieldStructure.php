<?php

namespace Formcraft;

use Formcraft\Support\Attr;
use Formcraft\ObjectClass;

/**
 * Renders a single field's HTML (label/legend, input, textarea, select,
 * or a group of fields) from the props array a FormFields::*Field() call
 * produced. FieldValidator (used by Field, which extends this class)
 * supplies the matching validation-rule logic.
 */
abstract class FieldStructure
{
    use FieldValidator;

    /**
     * Render a `key="value"` pair for every entry in $attr.
     */
    public function setAttrs(array $attr): string
    {
        return Attr::all($attr);
    }

    /**
     * Turn a dotted field name ("addresses.0.city") into the HTML array
     * input-name syntax the browser/Laravel expects ("addresses[0][city]").
     */
    public function createArrayInputName(string $name): string
    {
        $segments = explode(".", $name);
        $base = array_shift($segments);

        foreach ($segments as $segment) {
            $base .= "[{$segment}]";
        }

        return $base;
    }

    public function label($name, $props, $info): ObjectClass
    {
        $attr = $props['labelAttr'];
        $text = $this->resolveLabelText($name, $props);
        $labelAttr = $attr ? Attr::all($attr) : "";
        $nameID = $this->resolveFieldId($name, $props, $info, applyFormSetSuffix: true);

        return new ObjectClass([
            "__toString" => "<label for=\"{$nameID}\"{$labelAttr}>{$text}</label>",
            "text" => $text,
            "id" => $nameID,
            'attr' => $attr,
        ]);
    }

    public function legend($name, $props, $info): ObjectClass
    {
        $attr = $props['labelAttr'];
        $text = $this->resolveLabelText($name, $props);
        $labelAttr = $attr ? Attr::all($attr) : "";
        $nameID = $this->resolveFieldId($name, $props, $info);

        return new ObjectClass([
            "__toString" => "<legend {$labelAttr}>{$text}</legend>",
            "text" => $text,
            "id" => $nameID,
            "attr" => $attr,
        ]);
    }

    /**
     * The visible label/legend text: the explicit "label" prop if one was
     * given, otherwise the field name turned into a readable phrase
     * (dashes/underscores become spaces, dots are dropped, first letter capitalised).
     * When the "translate" prop is set, the resolved text is run through
     * Laravel's __() helper (so "label" can be a translation key).
     */
    private function resolveLabelText(string $name, array $props): string
    {
        $text = ($props['label'] ?? null) !== null
            ? $props['label']
            : ucfirst(str_replace(["-", "_", "."], [" ", " ", ""], $name));

        return ($props['translate'] ?? false) ? __($text) : $text;
    }

    /**
     * Runs $text through Laravel's __() helper when the field's "translate"
     * prop is set (used for placeholders, alongside resolveLabelText() for
     * label/legend text). Returns $text untouched otherwise, including null.
     */
    private function maybeTranslate($text, array $props)
    {
        return ($text && ($props['translate'] ?? false)) ? __($text) : $text;
    }

    /**
     * The id= a field's <label>/<legend> should point at: the field's own
     * explicit "id" prop if set (via a *Field(id: ...) builder arg or
     * changeProps("key", ["id" => ...])), then the id inherited from a
     * parent group field, otherwise the field name - with the form-set
     * index appended when this field belongs to a repeated form set
     * (labels only).
     */
    private function resolveFieldId(string $name, array $props, array $info, bool $applyFormSetSuffix = false): string
    {
        $id = $props["id"] ?? $info["fieldProps"]["id"] ?? $name;

        if ($applyFormSetSuffix && ($info['formSet']['init'] ?? false)) {
            $id .= "." . $info['formSet']['id'];
        }

        return $id;
    }

    public function input($name, $inputProps, $inputInfo): ObjectClass
    {
        $changeName = $inputInfo["changeName"] ?? null;
        $inputName = $inputInfo["fieldProps"]["inputName"] ?? ($changeName ?: $name);

        $inputID = $inputProps["id"] ?? $inputInfo["fieldProps"]["id"] ?? $name;
        $inputDataName = $inputInfo["fieldProps"]["inputDataName"] ?? $name;
        $inputDataName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputDataName
            : $inputDataName;

        $isChoiceType = in_array($inputProps["type"], ["radio", "checkbox"]);

        $valueCache = $isChoiceType
            ? $inputProps['value']
            : (($inputProps["cache"] ?? false) ? (old($inputDataName) ?? $inputProps["value"]) : $inputProps['value']);

        $isChecked = ($inputProps['checked'] ?? false) || (
            $isChoiceType
            && ($inputProps["cache"] ?? false)
            && (
                $inputProps["value"] == old($inputDataName)
                || $inputProps["value"] == ($inputInfo['inputData'][$inputName] ?? null)
                || $inputProps["value"] == ($inputInfo['initialValues'][$inputName] ?? null)
            )
        );

        $otherAttr = Attr::all($inputProps['attr'] ?? [])
            . Attr::single('value', $valueCache ? ($isChoiceType ? $inputProps["value"] : $valueCache) : null)
            . Attr::single('minLength', $inputProps['minLength'] ?? null)
            . Attr::single('maxlength', $inputProps['maxLength'] ?? null)
            . Attr::single('required', $inputProps['required'] ?? null)
            . Attr::double('accept', !empty($inputProps['accepts']) ? implode(",", $inputProps['accepts']) : null)
            . Attr::flag('multiple', $inputProps['multiple'] ?? null)
            . Attr::single('step', $inputProps['step'] ?? null)
            . Attr::single('min', $inputProps['min'] ?? null)
            . Attr::single('max', $inputProps['max'] ?? null)
            . ($isChecked ? " checked='checked'" : "")
            . Attr::single('placeholder', $this->maybeTranslate($inputProps['placeholder'] ?? null, $inputProps));

        $otherInputProps = [];
        if ($inputProps["type"] == "file") {
            $otherInputProps["uploadTo"] = $inputProps["uploadTo"];
            $otherInputProps["imageSize"] = $inputProps["imageSize"];
            $otherInputProps["oldFile"] = $inputProps["oldFile"];
            $otherInputProps["thumbnail"] = $inputProps["thumbnail"];
            $otherInputProps["accepts"] = $inputProps["accepts"] ?? null;
            $otherInputProps["fileType"] = $inputProps["fileType"];
            $otherInputProps["multiple"] = $inputProps["multiple"];
        }
        if ($isChoiceType) {
            $otherInputProps["is_checked"] = $isChecked;
        }

        $inputName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputName
            : $inputName;

        $inputID = ($inputInfo['formSet']['init'] ?? false)
            ? $inputID . "." . $inputInfo['formSet']['id']
            : $inputID;

        $datalistId = !empty($inputProps['datalist']) ? "{$inputID}_list" : null;

        $otherAttr .= Attr::flag('readonly', $inputProps['readonly'] ?? null)
            . Attr::flag('disabled', $inputProps['disabled'] ?? null)
            . Attr::double('autocomplete', $inputProps['autocomplete'] ?? null)
            . Attr::double('pattern', $inputProps['pattern'] ?? null)
            . Attr::double('list', $datalistId);

        $datalistHtml = "";
        if ($datalistId) {
            foreach ($inputProps['datalist'] as $optionValue) {
                $datalistHtml .= "<option value=\"{$optionValue}\"></option>";
            }
            $datalistHtml = "<datalist id=\"{$datalistId}\">{$datalistHtml}</datalist>";
        }

        return new ObjectClass([
            "__toString" => "<input type=\"{$inputProps['type']}\" id=\"{$inputID}\" name=\"{$inputName}\"  {$otherAttr}>{$datalistHtml}",
            "value" => $valueCache,
            "type" => $inputProps['type'],
            "name" => $inputName,
            "id" => $inputID,
            "placeholder" => $this->maybeTranslate($inputProps['placeholder'] ?? null, $inputProps),
            "attr" => $inputProps['attr'],
            "is_required" => $inputProps['required'],
            ...$otherInputProps,
        ]);
    }

    public function textarea($name, $inputProps, $inputInfo): ObjectClass
    {
        $changeName = $inputInfo["changeName"] ?? null;
        $inputName = $inputInfo["fieldProps"]["inputName"] ?? ($changeName ?: $name);

        $inputID = $inputProps["id"] ?? $inputInfo["fieldProps"]["id"] ?? $name;
        $inputDataName = $inputInfo["fieldProps"]["inputDataName"] ?? $name;
        $inputDataName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputDataName
            : $inputDataName;

        $valueCache = ($inputProps["cache"] ?? false) ? (old($inputDataName) ?? $inputProps["value"]) : $inputProps['value'];

        // NOTE: preserved from the original - this renders as `min=`, not `minlength=`.
        $otherAttr = Attr::all($inputProps['attr'] ?? [])
            . Attr::single('min', $inputProps['minLength'] ?? null)
            . Attr::single('maxlength', $inputProps['maxLength'] ?? null)
            . Attr::single('required', $inputProps['required'] ?? null)
            . Attr::single('placeholder', $this->maybeTranslate($inputProps['placeholder'] ?? null, $inputProps))
            . Attr::flag('readonly', $inputProps['readonly'] ?? null)
            . Attr::flag('disabled', $inputProps['disabled'] ?? null);

        $inputName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputName
            : $inputName;

        $inputID = ($inputInfo['formSet']['init'] ?? false)
            ? $inputID . "." . $inputInfo['formSet']['id']
            : $inputID;

        return new ObjectClass([
            "__toString" => "<textarea name=\"{$inputName}\" id=\"{$inputID}\"{$otherAttr}>{$valueCache}</textarea>",
            "type" => "textarea",
            "value" => $valueCache,
            "name" => $inputName,
            "placeholder" => $this->maybeTranslate($inputProps['placeholder'] ?? null, $inputProps),
            "id" => $inputID,
            "is_required" => $inputProps['required'],
            "attr" => $inputProps['attr'],
        ]);
    }

    public function select($name, $inputProps, $inputInfo): ObjectClass
    {
        $changeName = $inputInfo["changeName"] ?? null;
        $inputName = $inputInfo["fieldProps"]["inputName"] ?? ($changeName ?: $name);
        $inputDataName = $inputInfo["fieldProps"]["inputDataName"] ?? $name;
        $inputDataName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputDataName
            : $inputDataName;

        $valueCache = ($inputProps["cache"] ?? false) ? (old($inputDataName) ?? $inputProps["value"]) : $inputProps['value'];

        $otherAttr = Attr::all($inputProps['attr'] ?? [])
            . Attr::flag('multiple', $inputProps['multiple'] ?? null)
            . Attr::single('required', $inputProps['required'] ?? null)
            . Attr::flag('disabled', $inputProps['disabled'] ?? null);

        $optionsHtml = "";
        foreach ($inputProps['options'] ?? [] as $option) {
            $optAttr = !empty($option['attr']) ? Attr::all($option['attr']) : "";
            $selected = ($option['selected'] ?? false)
                ? " selected='selected'"
                : ((($inputProps["cache"] ?? false) && $valueCache == ($option['value'] ?? null)) ? " selected='selected'" : "");
            $text = $option['text'] ?? ($option['value'] ?? null);

            if (($option['value'] ?? null) !== null) {
                $optionValue = is_array($option['value']) ? $option['value'][0] : $option['value'];
                $optionsHtml .= "<option value=\"{$optionValue}\"{$optAttr}{$selected}>{$text}</option>";
            }
        }

        $inputID = $inputProps["id"] ?? $inputInfo["fieldProps"]["id"] ?? $name;

        $inputName = ($inputInfo['formSet']['init'] ?? false)
            ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $inputName
            : $inputName;

        return new ObjectClass([
            "__toString" => "<select id=\"{$inputID}\" name=\"{$inputName}\"{$otherAttr}>{$optionsHtml}</select>",
            "value" => $valueCache,
            "options" => $inputProps['options'],
            "name" => $inputName,
            "id" => $inputID,
            "type" => "select",
            "is_required" => $inputProps['required'],
            "attr" => $inputProps['attr'],
        ]);
    }

    /**
     * Render a GroupField: recursively renders each child field, threading
     * through the array/single value-type naming rules those children need
     * (e.g. "addresses[0][city]" naming for an array-typed group).
     */
    public function GroupField($name, $inputProps, $inputInfo): ObjectClass
    {
        $template = "";
        $templateObject = [];
        $tempInfo = [];
        $changeName = $inputInfo["changeName"] ?? null;

        foreach ($inputProps["fields"] ?? [] as $fieldKey => $field) {
            $inputInfo['changeName'] = ($changeName && ($changeName[$fieldKey] ?? null)) ? $changeName[$fieldKey] : null;

            $idInput = ($inputProps["id"] ?? $inputInfo["fieldProps"]["id"] ?? $name) . "." . $fieldKey;
            $tempInfo["fieldProps"]["id"] = $idInput;

            if ($inputProps["valueType"] == "array") {
                $groundName = $inputInfo["fieldProps"]["groundName"] ?? $name;
                $tempInfo["fieldProps"]["groundName"] = $groundName;

                $childName = $groundName . "." . $fieldKey;
                $tempInfo["fieldProps"]["inputName"] = $this->createArrayInputName($childName);
                $tempInfo["fieldProps"]["inputDataName"] = $childName;

                if ($field->props["group"] ?? false) {
                    $tempInfo["fieldProps"]["groundName"] = $childName;
                    $tempInfo["validateData"] = $inputInfo["validateData"];
                }
                $tempInfo["validateData"] = false;
            } elseif ($inputProps["valueType"] == "single") {
                $tempInfo["fieldProps"]["inputName"] = $name;
                $tempInfo["fieldProps"]["inputDataName"] = $name;
                $tempInfo["validateData"] = ($field->props["group"] ?? false) ? $inputInfo["validateData"] : false;
            }

            $template .= $field->toTemplate($fieldKey, [...$inputInfo, ...$tempInfo]);
            $templateObject[$fieldKey] = $field->getObject($fieldKey, [...$inputInfo, ...$tempInfo]);
        }

        return new ObjectClass([
            "__toString" => $template,
            "name" => $name,
            "type" => "group",
            ...$templateObject,
            "fields" => $templateObject,
        ]);
    }
}
