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
            // "min"/"minLength" and "max"/"maxLength" on an array-typed GroupField
            // constrain the *number of items* in the array (Laravel's "array" rule
            // combined with "min:"/"max:" validates the count, not string length).
            $rules['g'] = [...$rules['g'], ...$inputProps['validateRule'] ?? [], "array"];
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
        $attr = $inputProps['validateMessageAttribute'] ?? null;
        $isMultiple = $childrenKey !== $inputKey; // e.g. 'photo[]' -> childrenKey 'photo.*'

        if (!empty($attr)) {
            if (is_callable($attr)) {
                // Callable form: fn(int $index): string — called once per submitted
                // item, so each one gets its own name in messages. e.g.
                // fn ($i) => "Photo " . ($i + 1) turns "photo.0" into "Photo 1"
                // instead of the raw index Laravel would otherwise show.
                $items = $inputInfo['inputData'][$inputKey] ?? [];
                $attributeNames[$inputKey] = $attr(0);

                if ($isMultiple) {
                    $attributeNames[$childrenKey] = $attr(0); // wildcard fallback for any item not enumerated below
                    foreach (array_keys($items) as $index) {
                        $attributeNames[$inputKey . '.' . $index] = $attr($index);
                    }
                }
            } else {
                // Plain string form: same name everywhere for this field.
                $attributeNames[$inputKey] = $attr;

                // Multiple-value fields (multiple: true inputs, e.g. an ImageField with
                // 'photo[]') validate each item under the wildcard "<inputKey>.*" key.
                // Reuse the same friendly name there so per-item messages (e.g. a file
                // size/type error on one upload) don't fall back to "photo.0".
                if ($isMultiple) {
                    $attributeNames[$childrenKey] = $attr;
                }
            }
        }

        // Array-typed GroupFields validate each child under "<inputKey>.<childKey>"
        // (see getFieldArrayValidationRules()) and every item as a whole under
        // "<inputKey>.*" (see applyRuleToFields below). Give both a friendly name:
        // the group's own validateMessageAttribute covers the "<inputKey>.*" rules
        // (a callable works the same way as above, indexed per row), and each child
        // field's own validateMessageAttribute (set the normal way, e.g.
        // $f->CharField(validateMessageAttribute: 'City')) covers its rules.
        if (($inputProps["valueType"] ?? null) == "array") {
            if (!empty($attr)) {
                if (is_callable($attr)) {
                    $items = $inputInfo['inputData'][$inputKey] ?? [];
                    $attributeNames[$inputKey . ".*"] = $attr(0);
                    foreach (array_keys($items) as $index) {
                        $attributeNames[$inputKey . '.' . $index] = $attr($index);
                    }
                } else {
                    $attributeNames[$inputKey . ".*"] = $attr;
                }
            }
            $attributeNames = [...$attributeNames, ...$this->getFieldArrayAttributeNames($inputProps["fields"] ?? [], $inputKey)];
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
     * Build a "<childKey>" => "Friendly Name" map for an array-typed group's
     * children, using the exact same key format as
     * getFieldArrayValidationRules() (so every generated validation rule key
     * has a matching attribute-name entry when one was provided). Recurses
     * into nested array-typed groups the same way that method does. Only
     * children that were actually given a validateMessageAttribute are
     * included; everything else falls back to Laravel's default
     * (the key, prettified).
     */
    public function getFieldArrayAttributeNames($fields, $inputKey)
    {
        $names = [];

        foreach ($fields as $key => $field) {
            $childKey = $inputKey . "." . $key;

            if (!empty($field->props['validateMessageAttribute'])) {
                $names[$childKey] = $field->props['validateMessageAttribute'];
            }

            if (($field->props["valueType"] ?? null) == "array") {
                $names = [...$names, ...$this->getFieldArrayAttributeNames($field->props["fields"] ?? [], $childKey)];
            }
        }

        return $names;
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
            // minFiles/maxFiles (FileField/ImageField with multiple: true) constrain
            // the *number of uploaded files*, so - unlike min/max, which constrain each
            // file's size and therefore follow the field into the 'u' (per-item) bucket
            // once "multiple" flips it - these always land in 'g', the array's own key.
            if ($key == "minFiles") {
                $rule['g'][] = "min:" . $value;
            }
            if ($key == "maxFiles") {
                $rule['g'][] = "max:" . $value;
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
