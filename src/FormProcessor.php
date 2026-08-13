<?php

namespace Formcraft;

use Formcraft\FileManager;
use Formcraft\Support\FormTheme;
use Formcraft\Support\PlainTheme;
use Formcraft\ObjectClass;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Request;

/**
 * Base class for a Laravel form: define its fields via setFields(), then
 * use validate()/is_validated()/errors()/values()/save() to process a
 * submission, or echo the instance directly to render its HTML.
 *
 * Subclass and implement setFields():
 *
 *   class ContactForm extends FormProcessor
 *   {
 *       public function setFields(): LaravelFormTemplate
 *       {
 *           return new LaravelFormTemplate(fn (FormFields $f) => [
 *               'name'  => $f->CharField(),
 *               'email' => $f->EmailField(),
 *           ]);
 *       }
 *   }
 */
abstract class FormProcessor
{
    private array $inputData = [
        "validate" => false,
        "data" => [],
        "data_files" => [],
        'initialValues' => [],
        'changeName' => [],
        'theme' => null,
        'formSet' => [
            'id' => null,
            'init' => false,
            'label' => null,
        ],
    ];

    public $initialValues = [];

    private $MODEL;

    private array $MODEL_SETTINGS = [
        "fillable" => "__all__",
        "except" => [],
        "default_value" => [],
    ];

    private array $FIELDS_PROPS_CHANGE = [];

    private array $SAVE_KEY_CHANGE = [];

    private array $APPEND_FIELD_SET = [];

    private array $uploadedFiles = [];

    abstract public function setFields(): LaravelFormTemplate;

    /**
     * Build $num independent copies of $form (a FormProcessor class name),
     * named "{label}_0", "{label}_1", etc. - useful for "add another"
     * repeated field groups.
     */
    public static function formSet(string $form, int $num, string $label): FormSet
    {
        $instances = [];

        for ($i = 0; $i < $num; $i++) {
            $instance = new $form;
            $instance->markAsFormSetMember($label, $i);
            $instances[$label . "_" . $i] = $instance;
        }

        return new FormSet($instances, $label);
    }

    /**
     * Mark this instance as the $index'th member of a formSet() group,
     * which changes how its field names/ids are rendered (see
     * FieldStructure::input()/label(), which append the set's id).
     */
    private function markAsFormSetMember(string $label, int $index): void
    {
        $this->inputData["formSet"]['id'] = $index;
        $this->inputData["formSet"]['init'] = true;
        $this->inputData["formSet"]['label'] = $label;
    }

    public function getSetLabel(): ?string
    {
        return $this->inputData["formSet"]['label'];
    }

    public function initialValue(object|array $value): void
    {
        $this->inputData["initialValues"] = $value;
        $this->initialValues = $value;
    }

    /**
     * Set the widget theme (e.g. new BootstrapTheme(), new TailwindTheme(),
     * or your own FormTheme implementation) used to render every field in
     * this form that doesn't have its own "widget" override.
     */
    public function setTheme(FormTheme $theme): void
    {
        $this->inputData['theme'] = $theme;
    }

    public function getTheme(): FormTheme
    {
        return $this->inputData['theme'] ?? $this->defaultTheme();
    }

    /**
     * The theme used when setTheme() was never called. Override in a
     * FormProcessor subclass to give it a standing default, e.g.:
     *
     *   protected function defaultTheme(): FormTheme
     *   {
     *       return new BootstrapTheme();
     *   }
     */
    protected function defaultTheme(): FormTheme
    {
        return new PlainTheme();
    }

    public function setFillableAttribute(array $attributes): void
    {
        $this->MODEL_SETTINGS["fillable"] = $attributes;
    }

    public function changeFieldName(array $attributes): void
    {
        $this->inputData['changeName'] = $attributes;
    }

    public function addToExceptAttribute(array $attributes): void
    {
        $this->MODEL_SETTINGS["except"] = [...$this->MODEL_SETTINGS["except"], ...$attributes];
    }

    public function setExceptAttribute(array $attributes): void
    {
        $this->MODEL_SETTINGS["except"] = $attributes;
    }

    public function appendFields(callable $callback): void
    {
        $this->APPEND_FIELD_SET = array_merge($this->APPEND_FIELD_SET, $callback(new FormFields()));
    }

    public function changeProps(string $key, array $keyValue): void
    {
        $this->FIELDS_PROPS_CHANGE[$key] = $keyValue;
    }

    public function validate(array $data, array $files = []): void
    {
        $this->inputData['data'] = $data;
        if (count($files) > 0) {
            $this->inputData['data_files'] = $files;
        }
        $this->inputData['validate'] = true;
    }

    public function is_validated(): bool
    {
        $this->inputData['theme'] = $this->getTheme();

        return $this->init()->allValidated($this->inputData);
    }

    /**
     * The keys among the currently submitted data() whose value differs
     * from this form's initialValue() for that key (UnitEnum values are
     * compared by their scalar ->value). Only keys actually present in the
     * submitted data are considered.
     */
    public function dirty(): array
    {
        $dirty = [];

        foreach ($this->inputData['data'] as $key => $submittedValue) {
            $initial = $this->normalizeForCompare($this->getInitialValue($key));
            $submitted = $this->normalizeForCompare($submittedValue);

            if ($initial !== $submitted) {
                $dirty[] = $key;
            }
        }

        return $dirty;
    }

    public function isDirty(string $key): bool
    {
        return in_array($key, $this->dirty());
    }

    private function getInitialValue(string $key)
    {
        return is_array($this->initialValues)
            ? ($this->initialValues[$key] ?? null)
            : ($this->initialValues->$key ?? null);
    }

    private function normalizeForCompare($value)
    {
        return $value instanceof \UnitEnum ? $value->value : $value;
    }

    public function setModel($model): void
    {
        $this->MODEL = $model;
    }

    public function getModel()
    {
        return $this->MODEL;
    }

    /**
     * Build the LaravelFormTemplate for this request: start from
     * setFields(), then layer on any appendFields()/changeProps() calls
     * made on this instance.
     */
    private function init(): LaravelFormTemplate
    {
        $fields = $this->setFields();
        $fields->appendFields($this->APPEND_FIELD_SET);

        foreach ($this->FIELDS_PROPS_CHANGE as $key => $keyValue) {
            foreach ($keyValue as $propKey => $value) {
                $fields->changeProps($key, $propKey, $value);
            }
        }

        return $fields;
    }

    /**
     * @return ObjectClass[] every compiled field, keyed by field name.
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->init()->getFields() as $key => $field) {
            $key = preg_replace('/\[.*?\]/', '', $key);
            $fields[$key] = $field->getObject($key, $this->buildFieldInfo());
        }

        return $fields;
    }

    public function errors(): ObjectClass
    {
        $errors = collect($this->collectErrors($this->init()->getFields(), $this->inputData['changeName']));

        return new ObjectClass([
            "all" => fn () => $errors->map(fn ($error) => implode(", ", $error))->all(),
            "messages" => fn () => $errors->toArray(),
            "get" => fn ($key) => $errors->get($key[0]) ?? null,
            "first" => fn () => $errors->first()[0] ?? null,
            "last" => fn () => $errors->last()[0] ?? null,
        ]);
    }

    /**
     * Recursively gather validation error messages for every non-ignored,
     * non-group field (group fields are flattened into "parent.child" keys).
     */
    protected function collectErrors($fields, $changeName, ?string $groupName = null): array
    {
        $errors = [];
        $changeName = $changeName ?? [];

        foreach ($fields as $key => $field) {
            if ($field->props["ignore"] ?? false) {
                continue;
            }

            $isPlainGroup = ($field->props["group"] ?? false)
                && ($field->props["valueType"] ?? null) !== "array"
                && ($field->props["valueType"] ?? null) !== "single";

            if ($isPlainGroup) {
                $childGroupName = $groupName ? $groupName . "." . $key : $key;
                $errors = [...$errors, ...$this->collectErrors($field->props["fields"], $changeName[$key] ?? null, $childGroupName)];
                continue;
            }

            $fieldInfo = $this->buildFieldInfo($changeName[$key] ?? false);
            $fieldErrors = $field->getObject($key, $fieldInfo)->errors->toArray();

            if (count($fieldErrors) > 0) {
                $errors[$groupName ? "{$groupName}.{$key}" : $key] = $fieldErrors;
            }
        }

        return $errors;
    }

    public function values(): ObjectClass
    {
        return new ObjectClass($this->getFieldsValue($this->init()->getFields()));
    }

    /**
     * Resolve each field's submitted value, following select-option
     * matching and (for uploaded files) either the raw upload or its
     * already-uploaded filename, depending on the flags passed.
     */
    private function getFieldsValue($fields, bool $includeField = false, bool $uploadFile = false, bool $includeHashValue = false): array
    {
        $inputValues = [];
        $this->reformInputData();

        foreach ($fields as $key => $field) {
            $key = preg_replace('/\[.*?\]/', '', $key);

            if (array_key_exists($key, $this->inputData["data"])) {
                $inputValue = $this->resolveFieldValue($key, $field, $uploadFile);

                if (($field->props["hashValue"] ?? false) && $includeHashValue) {
                    $inputValue = Hash::make($inputValue);
                }

                if ($includeField) {
                    $inputValues[$key] = [
                        "value" => $inputValue,
                        "fields" => $field,
                    ];
                } elseif (array_key_exists($key, $this->inputData["data_files"] ?? [])) {
                    $inputValues[$key] = $this->setFieldFileValue($inputValue, $this->uploadedFiles[$key] ?? null);
                } else {
                    $inputValues[$key] = $inputValue;
                }
            }

            if ($field->props["group"] ?? false) {
                $inputValues = [...$inputValues, ...$this->getFieldsValue($field->props["fields"] ?? [], $includeField, $uploadFile, $includeHashValue)];
            }
        }

        return $inputValues;
    }

    private function resolveFieldValue(string $key, $field, bool $uploadFile)
    {
        $rawValue = $this->inputData["data"][$key] ?? null;
        $hasFile = !empty($this->inputData["data_files"][$key]);

        if ($hasFile) {
            if ($uploadFile) {
                return $rawValue;
            }

            if (!is_array($rawValue)) {
                return $rawValue;
            }

            $resolved = [];
            foreach ($rawValue as $itemKey => $itemValue) {
                $resolved[$itemKey] = File::isFile($itemValue)
                    ? ($this->uploadedFiles[$key][$itemKey] ?? null)
                    : $itemValue;
            }
            return $resolved;
        }

        if ($field->type !== "select") {
            return $rawValue;
        }

        $matchedOption = collect($field->props["options"])->first(function ($option) use ($rawValue) {
            if (!is_array($option)) {
                return $option == $rawValue;
            }
            $value = $option['value'];
            return is_array($value) ? $value[0] == $rawValue : $value == $rawValue;
        });

        if (!is_array($matchedOption)) {
            return $matchedOption;
        }

        return is_array($matchedOption['value']) ? $matchedOption['value'][1] : $matchedOption['value'];
    }

    private function setFieldFileValue($fieldsValue, $uploadedFiles)
    {
        if (is_array($fieldsValue)) {
            $resolved = [];
            foreach ($fieldsValue as $key => $value) {
                $resolved[$key] = $this->setFieldFileValue($value, $uploadedFiles[$key] ?? null);
            }
            return $resolved;
        }

        if (File::isFile($fieldsValue) || $fieldsValue instanceof \Illuminate\Http\UploadedFile) {
            return $uploadedFiles ?? null;
        }

        return $fieldsValue;
    }

    public function save()
    {
        return $this->setModelAttribute()->save();
    }

    /**
     * Copy every fillable, non-excepted field's value onto the bound
     * model, then apply any configured default attribute values.
     */
    public function setModelAttribute()
    {
        $fields = $this->init()->getFields();
        $flatFields = $this->flattenFields($fields);

        $fillable = $this->MODEL_SETTINGS["fillable"] === "__all__"
            ? array_keys($this->inputData["data"])
            : $this->MODEL_SETTINGS["fillable"];

        $except = $this->MODEL_SETTINGS["except"];
        $fillable = array_filter($fillable, fn ($attribute) => !in_array($attribute, $except));

        $formValues = new ObjectClass($this->getFieldsValue($fields, includeHashValue: true));

        $this->storeDefaultAttributeValues();

        foreach ($fillable as $inputKey) {
            if (!array_key_exists($inputKey, $formValues->toArray())) {
                continue;
            }

            $value = $formValues->$inputKey;
            $saveKey = $this->resolveSaveKey($inputKey, $flatFields);

            // A file field uploaded with a "thumbnail" prop resolves to
            // ["filename" => ..., "thumbnail" => ...] (see uploadSingleFile()).
            // Write the main filename to its usual saveAs, and - when the
            // field also declares "thumbnailSaveAs" - the thumbnail's
            // filename to that separate model attribute.
            if (is_array($value) && array_key_exists('filename', $value) && array_key_exists('thumbnail', $value)) {
                $this->assignModelAttribute($this->MODEL, $saveKey, $value['filename']);

                $thumbnailSaveKey = $flatFields[$inputKey]->props['thumbnailSaveAs'] ?? null;
                if ($thumbnailSaveKey) {
                    $this->assignModelAttribute($this->MODEL, $thumbnailSaveKey, $value['thumbnail']);
                }

                continue;
            }

            $this->assignModelAttribute($this->MODEL, $saveKey, $value);
        }

        return $this->MODEL;
    }

    /**
     * Flatten a fields array (as returned by LaravelFormTemplate::getFields())
     * so every group field's children are reachable by their own key
     * alongside the top-level fields - matching how getFieldsValue() already
     * flattens group children's values into the same top-level value array.
     *
     * @param Field[] $fields
     * @return Field[]
     */
    private function flattenFields(array $fields): array
    {
        $flat = [];

        foreach ($fields as $key => $field) {
            $flat[$key] = $field;

            if ($field->props["group"] ?? false) {
                $flat = [...$flat, ...$this->flattenFields($field->props["fields"] ?? [])];
            }
        }

        return $flat;
    }

    /**
     * The model attribute a field's value should be written to: the
     * "saveAs" override for that key set via changeSaveKey(), then the
     * field's own "saveAs" prop (set via *Field(saveAs: ...) or
     * changeProps($key, ["saveAs" => ...])), otherwise the field key
     * itself (the current default behaviour, unchanged).
     */
    private function resolveSaveKey(string $inputKey, array $flatFields): string
    {
        return $this->SAVE_KEY_CHANGE[$inputKey]
            ?? $flatFields[$inputKey]->props['saveAs']
            ?? $inputKey;
    }

    /**
     * Override, at the instance level, which model attribute a field's
     * value is written to on save() - without touching setFields().
     * Example: $form->changeSaveKey(['name' => 'full_name']);
     */
    public function changeSaveKey(array $mapping): void
    {
        $this->SAVE_KEY_CHANGE = array_merge($this->SAVE_KEY_CHANGE, $mapping);
    }

    /**
     * Assign $value to $model's $path attribute. A dotted $path (e.g.
     * "profile.bio", from a saveAs like that) is followed into an
     * already-loaded relation/related model instead of a literal attribute
     * name - the relation itself is never created, so if any segment isn't
     * already set on the model, the assignment is silently skipped rather
     * than erroring.
     */
    private function assignModelAttribute($model, string $path, $value): void
    {
        if (!str_contains($path, '.')) {
            $model->$path = $value;
            return;
        }

        $segments = explode('.', $path);
        $lastKey = array_pop($segments);

        $target = $model;
        foreach ($segments as $segment) {
            if (!isset($target->$segment)) {
                return;
            }
            $target = $target->$segment;
        }

        $target->$lastKey = $value;
    }

    public function setDefaultAttributeValue(array $default)
    {
        return $this->MODEL_SETTINGS["default_value"] = $default;
    }

    private function storeDefaultAttributeValues(): void
    {
        foreach ($this->MODEL_SETTINGS["default_value"] as $key => $value) {
            $this->MODEL->$key = $value;
        }
    }

    /**
     * Re-key $this->inputData['data']/'data_files' from a renamed field's
     * new name back to the field's original name, using changeFieldName().
     */
    private function reformInputData(): void
    {
        $this->reformDataset('data');
    }

    private function reformFileInputData(): void
    {
        $this->reformDataset('data_files');
    }

    private function reformDataset(string $datasetKey): void
    {
        $changeName = $this->flattenArrayWithKeys($this->inputData['changeName']);

        foreach ($changeName as $oldKey => $newKey) {
            if (array_key_exists($newKey, $this->inputData[$datasetKey])) {
                $this->inputData[$datasetKey][$oldKey] = $this->inputData[$datasetKey][$newKey];
                unset($this->inputData[$datasetKey][$newKey]);
            }
        }
    }

    private function flattenArrayWithKeys(array $data): array
    {
        $flattened = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $flattened = array_merge($this->flattenArrayWithKeys($value), $flattened);
            } else {
                $flattened[$key] = $value;
            }
        }

        return $flattened;
    }

    public function getUploadedFiles(): ObjectClass
    {
        return new ObjectClass($this->uploadedFiles);
    }

    public function uploadFiles(bool $return_with_path = false): void
    {
        if (count($this->inputData['data_files']) == 0) {
            $this->inputData['data_files'] = Request::allFiles();
            $this->reformFileInputData();
        }

        $fieldsValue = $this->getFieldsValue($this->init()->getFields(), true, true);
        $this->uploadedFiles = $this->uploadFile($this->inputData['data_files'], $fieldsValue, returnWithPath: $return_with_path);
    }

    /**
     * Recursively upload every file in $files, following $fieldsValue to
     * find each file's upload settings (destination, resize, thumbnail...),
     * and descending into groupField children as needed.
     */
    private function uploadFile($files, $fieldsValue, bool $inGroup = false, bool $returnWithPath = false): array
    {
        $uploaded = [];

        foreach ($files as $key => $value) {
            $field = $inGroup ? ($fieldsValue[$key] ?? null) : ($fieldsValue[$key]["fields"] ?? null);

            if (($field->type ?? null) == "groupField") {
                $uploaded[$key] = $this->uploadFile($value, $field->props["fields"], true, $returnWithPath);
                continue;
            }

            if (is_array($value)) {
                foreach ($value as $fileKey => $fileValue) {
                    $uploaded[$key][$fileKey] = $this->uploadMultipleFiles($fileValue, $field, $returnWithPath);
                }
            } else {
                $uploaded[$key] = $this->uploadSingleFile($value, $field, $returnWithPath);
            }
        }

        return $uploaded;
    }

    private function uploadMultipleFiles($files, $field, bool $returnWithPath): array
    {
        $uploaded = [];

        foreach ($files as $key => $value) {
            $uploaded[$key] = is_array($value)
                ? $this->uploadMultipleFiles($value, $field, $returnWithPath)
                : $this->uploadSingleFile($value, $field, $returnWithPath);
        }

        return $uploaded;
    }

    /**
     * Upload one file for a field. Returns the plain filename (or
     * "path/filename" when $returnWithPath) when the field has no
     * thumbnail configured - unchanged from before. When the field's
     * "thumbnail" prop is set, returns ["filename" => ..., "thumbnail" => ...]
     * instead, so the thumbnail's filename is available from values() /
     * getUploadedFiles() and can be saved to its own model attribute (see
     * "thumbnailSaveAs" in setModelAttribute()).
     */
    private function uploadSingleFile($file, $field, bool $returnWithPath)
    {
        $input = $field->props;

        $uploaded = $this->fileUploader(
            $file,
            $input["uploadTo"],
            $input["imageSize"] ?? null,
            $input["oldFile"] ?? null,
            $input["thumbnail"] ?? null,
            $input["filename"] ?? null,
            $input["thumbnailTo"] ?? null,
            $input["thumbnailName"] ?? null,
            $input["oldThumbnail"] ?? null,
        );

        $filename = $returnWithPath ? $uploaded->path . "/" . $uploaded->filename : $uploaded->filename;

        if (empty($input["thumbnail"])) {
            return $filename;
        }

        $thumbDirectory = $uploaded->thumbPath ?: $uploaded->path;
        $thumbnail = $returnWithPath ? $thumbDirectory . "/" . $uploaded->thumbFilename : $uploaded->thumbFilename;

        return ["filename" => $filename, "thumbnail" => $thumbnail];
    }

    private function fileUploader($file, $location, $size = null, $old = null, $thumb = null, $filename = null, $thumbLocation = null, $thumbFilename = null, $oldThumb = null): FileManager
    {
        $fileManager = new FileManager($file);
        $fileManager->path = $location;
        $fileManager->size = $size;
        $fileManager->old = $old;
        $fileManager->thumb = $thumb;
        $fileManager->filename = $filename;
        $fileManager->thumbPath = $thumbLocation;
        $fileManager->thumbFilename = $thumbFilename;
        $fileManager->oldThumb = $oldThumb;
        $fileManager->upload();

        return $fileManager;
    }

    /**
     * Assemble the $infos array LaravelFormTemplate/Field need, optionally
     * overriding "changeName" for a specific field lookup.
     */
    private function buildFieldInfo($changeName = null): array
    {
        return [
            "inputData" => $this->inputData["data"],
            "validateData" => $this->inputData['validate'],
            "formSet" => $this->inputData['formSet'],
            "initialValues" => $this->inputData['initialValues'],
            "changeName" => $changeName,
            "theme" => $this->getTheme(),
        ];
    }

    public function __toString(): string
    {
        $this->inputData['theme'] = $this->getTheme();

        return $this->init()->compileTemplate($this->inputData);
    }

    public function __get($name)
    {
        $this->inputData['theme'] = $this->getTheme();

        return $this->init()->getObject($name, $this->inputData);
    }

    public function get(string $key)
    {
        return $this->$key;
    }
}
