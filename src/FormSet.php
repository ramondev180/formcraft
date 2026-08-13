<?php

namespace Formcraft;

use Formcraft\Support\FormTheme;
use Formcraft\ObjectClass;
use Illuminate\Support\Facades\Request;

/**
 * A repeated group of identical FormProcessor instances (e.g. "give me 3
 * copies of AddressForm, named address_0 / address_1 / address_2"),
 * produced by FormProcessor::formSet().
 *
 * This was previously an anonymous class defined inline inside
 * FormProcessor::formSet(); it's pulled out here so it can be
 * type-hinted, documented, and reused/tested independently.
 */
class FormSet
{
    /** @var FormProcessor[] keyed by "{label}_{index}" */
    public array $fieldObj = [];

    public string $label;

    public function __construct(array $fieldObj, string $label)
    {
        $this->fieldObj = $fieldObj;
        $this->label = $label;
    }

    /**
     * @return FormProcessor[] each with ->setId / ->setName populated,
     *         ready to be rendered individually.
     */
    public function set(): array
    {
        $htmlObj = [];

        foreach ($this->fieldObj as $key => $form) {
            $form->setId = $this->indexFromKey($key);
            $form->setName = $key;
            $htmlObj[] = $form;
        }

        return $htmlObj;
    }

    public function getField(int $index): ?FormProcessor
    {
        return $this->fieldObj[$this->label . "_" . $index] ?? null;
    }

    public function changeProps(int $index, string $key, $value): void
    {
        $this->fieldObj[$this->label . "_" . $index]?->changeProps($key, $value);
    }

    public function initialValue(array $values): void
    {
        foreach ($this->fieldObj as $key => $field) {
            $id = $this->indexFromKey($key);
            $field->initialValue($values[$id] ?? []);
        }
    }

    /**
     * Apply the same theme (see FormProcessor::setTheme()) to every form in the set.
     */
    public function setTheme(FormTheme $theme): void
    {
        foreach ($this->fieldObj as $field) {
            $field->setTheme($theme);
        }
    }

    public function errors(): ObjectClass
    {
        return new ObjectClass([
            "all" => fn () => $this->getErrors('all'),
            "messages" => fn () => $this->getErrors('messages'),
            "get" => fn () => $this->getErrors('get'),
            "first" => fn () => $this->getErrors('first'),
            "last" => fn () => $this->getErrors('last'),
            'toListKey' => function () {
                $listed = [];
                foreach ($this->getErrors('messages') as $key => $errorMessages) {
                    foreach ($errorMessages as $errKey => $error) {
                        $listed[$errKey . '.' . $key] = $error;
                    }
                }
                return $listed;
            },
        ]);
    }

    private function getErrors(string $method): array
    {
        $errors = [];

        foreach ($this->fieldObj as $key => $field) {
            $errors[$this->indexFromKey($key)] = $field->errors()->$method();
        }

        return $errors;
    }

    public function removeField(int $id): void
    {
        unset($this->fieldObj[$this->label . "_" . $id]);
    }

    public function collect()
    {
        $fields = [];

        foreach ($this->fieldObj as $key => $field) {
            $fields[$this->indexFromKey($key)] = $field;
        }

        return collect($fields);
    }

    public function uploadFiles(): void
    {
        foreach ($this->fieldObj as $field) {
            $field->uploadFiles();
        }
    }

    /**
     * Run $callback against every FormProcessor instance in the set - the
     * FormSet equivalent of Laravel's Collection::each(). Typical use is
     * binding each row's own model right before save():
     *
     *   $items->each(fn ($form) => $form->setModel(new OrderItem(['order_id' => $order->id])));
     */
    public function each(callable $callback): void
    {
        foreach ($this->fieldObj as $field) {
            $callback($field);
        }
    }

    /**
     * @deprecated Use each() instead - kept only as an alias so existing
     * calls to beforeProcess() keep working.
     */
    public function beforeProcess(callable $callback): void
    {
        $this->each($callback);
    }

    /**
     * Validate every form in the set against a flat request payload,
     * splitting it back out by each form's "{key}_" field-name prefix.
     */
    public function validate(array $data, array $files = []): void
    {
        $files = count($files) > 0 ? $files : Request::allFiles();

        foreach ($this->fieldObj as $key => $field) {
            $prefix = $key . '_';

            $fieldData = collect($data)
                ->filter(fn ($_, $k) => str_starts_with($k, $prefix))
                ->mapWithKeys(fn ($value, $k) => [substr($k, strlen($prefix)) => $value]);

            $fieldFiles = collect($files)
                ->filter(fn ($_, $k) => str_starts_with($k, $prefix))
                ->mapWithKeys(fn ($file, $k) => [substr($k, strlen($prefix)) => $file]);

            $field->validate($fieldData->toArray(), $fieldFiles->toArray());
        }
    }

    public function is_validated(): bool
    {
        return collect($this->fieldObj)->every(fn ($field) => $field->is_validated());
    }

    public function save(): array
    {
        $saved = [];

        foreach ($this->fieldObj as $key => $field) {
            $saved[$this->indexFromKey($key)] = $field->save();
        }

        return $saved;
    }

    public function __toString(): string
    {
        return implode("", array_map('strval', $this->fieldObj));
    }

    /**
     * "{label}_{index}" -> "{index}", e.g. "address_2" -> "2".
     */
    private function indexFromKey(string $key): string
    {
        preg_match('/^' . preg_quote($this->label, '/') . '_(.*)$/', $key, $match);

        return $match[1] ?? '';
    }
}
