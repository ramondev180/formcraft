<?php

namespace Formcraft;

use Formcraft\ObjectClass;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;

/**
 * Builds and runs the Laravel validation rules for a single field.
 *
 * Internally, rules are split into two buckets:
 *   'g' (general)  - rules applied to the field's own key.
 *   'u' (per-unit) - rules applied to each item, for fields whose value
 *                    is an array (multiple="true" inputs, or array-typed
 *                    group fields).
 * Used by Field (via FieldStructure).
 */
trait FieldValidator
{
    public function validateField($name, $inputProps, $inputInfo)
    {
        $changeName = $inputInfo['changeName'] ?? null;
        $keyName = ($changeName && is_string($changeName)) ? $changeName : $name;

        $inputKey = preg_replace('/\[.*?\]/', '', $keyName);

        $childrenKey = preg_replace('/\[(.*?)\]/', '.$1', $keyName);
        $childrenKey = preg_replace('/\.$/', '.*', $childrenKey);

        $rules = $this->createRule($inputProps);

        if ($inputProps["multiple"] ?? false) {
            $rules['u'] = [...$rules['u'], ...$inputProps['validateRule'] ?? []];
        } elseif (($inputProps["valueType"] ?? null) === "array") {
            $rules['g'] = [...$inputProps['validateRule'] ?? [], "array"];
            $rules['u'] = ["33"];
        } else {
            $rules['g'] = [...$rules['g'], ...$inputProps['validateRule'] ?? []];
        }

        $validationRules = [$inputKey => [...$rules['g']]];

        if ($childrenKey !== $inputKey) {
            $validationRules[$childrenKey] = $rules["u"];
        }

        if (($inputProps["valueType"] ?? null) == "array") {
            if (count($inputProps['applyRuleToFields']) > 0) {
                $validationRules[$inputKey . ".*"] = $inputProps['applyRuleToFields'];
            }
            $validationRules = [...$validationRules, ...$this->getFieldArrayValidationRules($inputProps["fields"], $inputKey)];
        }

        $attributeNames = [];
        if (!empty($inputProps['validateMessageAttribute'])) {
            $attributeNames = [$inputKey => $inputProps['validateMessageAttribute']];
        }

        $validate = Validator::make($inputInfo['inputData'], $validationRules, $inputProps['validateMessageRule'] ?? [], $attributeNames);

        if (!empty($inputProps['validate'])) {
            $customValidation = $inputProps['validate'](new ObjectClass($inputInfo['inputData']));
            if ($customValidation !== true && is_string($customValidation)) {
                $validate->after(function ($validator) use ($name, $customValidation) {
                    $validator->errors()->add($name, $customValidation);
                });
            }
        }

        if (!empty($inputInfo['inputData'][$keyName]) && ($inputProps['type'] ?? null) != "file") {
            $inputName = ($inputInfo['formSet']['init'] ?? false)
                ? $inputInfo['formSet']['label'] . "_" . $inputInfo['formSet']['id'] . "_" . $name
                : $name;
            Session::flash('_old_input.' . $inputName, $inputInfo['inputData'][$keyName]);
        }

        return $validate;
    }

    /**
     * Build validation rules for each child field of an array-typed group
     * (e.g. "addresses.*.city", "addresses.*.zip"), recursing into any
     * nested array-typed groups.
     */
    public function getFieldArrayValidationRules($fields, $inputKey)
    {
        $rules = [];

        foreach ($fields as $key => $field) {
            if (($field->props["valueType"] ?? null) == "array") {
                $childKey = $inputKey . "." . $key;
                $rules[$childKey] = [...$this->createRule($field->props)["g"], "array", ...$field->props["validateRule"]];
                $rules = [...$rules, ...$this->getFieldArrayValidationRules($field->props["fields"], $childKey)];
            } else {
                $rules[$inputKey . "." . $key] = [...$this->createRule($field->props)["g"], ...$field->props["validateRule"]];
            }
        }

        return $rules;
    }

    /**
     * Translate a field's props into Laravel validation rule strings,
     * split into the 'g' (general) and 'u' (per-array-item) buckets.
     */
    private function createRule($fieldInfo)
    {
        $rule = ["g" => [], "u" => []];

        foreach ($fieldInfo as $key => $value) {
            if (!$value) {
                continue;
            }

            if ($key == "multiple") {
                $rule['g'][] = "array";
            }
            if ($key == "required") {
                $rule['g'][] = "required";
            }

            $bucket = in_array("array", $rule['g']) ? 'u' : 'g';

            if ($key == "required" && !in_array("required", $rule[$bucket])) {
                $rule[$bucket][] = "required";
            }

            if ($key == "options") {
                $values = collect($value)->map(function ($option) {
                    if (is_array($option)) {
                        $optionValue = $option["value"];
                        return is_array($optionValue) ? $optionValue[0] : $optionValue;
                    }
                    return $option;
                })->toArray();
                $rule[$bucket][] = "in:" . implode(",", $values);
            }

            if ($key == "fileType") {
                $rule[$bucket][] = $value;
            }
            if ($key == "fileMimes") {
                $rule[$bucket][] = "mimes:" . implode(',', $value);
            }
            if (in_array($key, ["min", "minLength"])) {
                $rule[$bucket][] = "min:" . $value;
            }
            if (in_array($key, ["max", "maxLength"])) {
                $rule[$bucket][] = "max:" . $value;
            }
        }

        $bucket = in_array("array", $rule['g']) ? 'u' : 'g';

        if (($fieldInfo["type"] ?? null) == "email") {
            $rule[$bucket][] = "email";
        }
        if (($fieldInfo["type"] ?? null) == "number") {
            $rule[$bucket][] = "numeric";
        }
        if (($fieldInfo["type"] ?? null) == "url") {
            $rule[$bucket][] = "url";
        }

        return $rule;
    }
}
