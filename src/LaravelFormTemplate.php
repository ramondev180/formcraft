<?php

namespace Formcraft;

use Formcraft\Support\PlainTheme;
use Exception;

/**
 * The set of fields returned by a FormProcessor's setFields() callback.
 * Handles rendering the whole form, validating every field, and reaching
 * into nested group fields by path (e.g. "address/city").
 */
class LaravelFormTemplate
{
    /** @var Field[] */
    private array $fields;

    public function __construct(callable $callback)
    {
        $this->fields = $callback(new FormFields());
    }

    public function appendFields(array $fields): void
    {
        $this->fields = array_merge($this->fields, $fields);
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Update a prop on a field, or on a nested field inside a group when
     * $fieldKey uses "parent/child" path syntax.
     */
    public function changeProps(string $fieldKey, string $propKey, $propValue): void
    {
        $isGroupPath = preg_match('/(.*)\/.(.*)$/', $fieldKey);

        if (!$isGroupPath) {
            $this->fields[$fieldKey]->changeProps($propKey, $propValue);
            return;
        }

        $pathSegments = collect(explode("/", $fieldKey))
            ->filter(fn ($segment) => $segment != "")
            ->toArray();

        $field = $this->fields[$fieldKey] ?? null;
        $currentFields = $this->fields;

        foreach ($pathSegments as $index => $segment) {
            if (count($pathSegments) - 1 <= $index) {
                $field[$segment]->changeProps($propKey, $propValue);
            } elseif ($currentFields[$segment]->type == "groupField") {
                $field = $currentFields[$segment]->props["fields"];
                $currentFields = $field;
            } else {
                $field = $currentFields[$segment];
            }
        }
    }

    public function compileTemplate(array $inputData): string
    {
        $compiled = [];

        foreach ($this->fields as $key => $field) {
            if ($field->props["ignore"] ?? false) {
                continue;
            }

            $compiled[] = $field->toTemplate($key, $this->buildFieldInfo($key, $inputData));
        }

        return implode("", $compiled);
    }

    public function allValidated(array $inputData): bool
    {
        return $this->setValidator($this->fields, $inputData);
    }

    private function setValidator($fields, array $inputData, bool $alreadyCompiled = false): bool
    {
        foreach ($fields as $key => $field) {
            if ($field->props["ignore"] ?? false) {
                continue;
            }

            $validation = $alreadyCompiled
                ? $field
                : $field->getObject($key, $this->buildFieldInfo($key, $inputData));

            if ($validation->input->type == "group") {
                if (!$this->setValidator($validation->input->fields, $inputData, true)) {
                    return false;
                }
            }

            if ($validation->validate && !$validation->validate->passes()) {
                return false;
            }
        }

        return true;
    }

    public function getObject(string $name, array $inputData)
    {
        return $this->fields[$name]->getObject($name, $this->buildFieldInfo($name, $inputData));
    }

    /**
     * Assemble the $infos array every Field::toTemplate()/getObject() call needs.
     */
    private function buildFieldInfo(string $key, array $inputData): array
    {
        return [
            "inputData" => $inputData["data"],
            "validateData" => $inputData['validate'],
            "formSet" => $inputData['formSet'],
            "initialValues" => $inputData['initialValues'],
            "changeName" => $inputData['changeName'][$key] ?? false,
            "theme" => $inputData['theme'] ?? new PlainTheme(),
        ];
    }
}
