<?php

namespace Formcraft;

use Formcraft\FileManager;

/**
 * Fluent, Django-inspired field builders used inside a FormProcessor's
 * setFields() callback, e.g.:
 *
 *   fn (FormFields $f) => [
 *       'name'  => $f->CharField(label: 'Full name'),
 *       'email' => $f->EmailField(),
 *   ]
 *
 * Each *Field() method's parameter names are chosen to match, one-for-one,
 * the prop keys that FieldStructure/Field expect (e.g. the $minLength
 * parameter becomes the "minLength" prop). Because of that, every method
 * body can build its props array with get_defined_vars() instead of
 * repeating each name twice as "key" => $key. Where a method needs a prop
 * that isn't also a parameter (like the fixed "type" for CharField, or
 * "group" => true for GroupField), it just assigns that local variable
 * before calling get_defined_vars() - and any purely-local helper variable
 * that isn't a real prop is unset() before the props array is returned.
 */
class FormFields
{
    public function InputField(string $type, bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        return $this->createField("input", get_defined_vars());
    }

    public function CharField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "text";

        return $this->createField("input", get_defined_vars());
    }

    public function DateField(bool $required = true, string $format = null, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "date";

        // Preserved as-is from the original: $validateRule is nested as a single
        // element here rather than spread into the default rules. Flagging in
        // case that was meant to be [...$defaultRules, ...$validateRule].
        $defaultRules = $format ? ["date", $format] : ["date"];
        $validateRule = [...$defaultRules, $validateRule];

        $props = get_defined_vars();
        unset($props['format'], $props['defaultRules']);

        return $this->createField("input", $props);
    }

    public function CheckBoxField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, $checked = false, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "checkbox";

        return $this->createField("input", get_defined_vars());
    }

    public function TextareaField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        return $this->createField("textarea", get_defined_vars());
    }

    public function PasswordField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, $cache = false, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $hashValue = true, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "password";

        return $this->createField("input", get_defined_vars());
    }

    public function EmailField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, null|int $minLength = null, null|int $maxLength = null, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "email";

        return $this->createField("input", get_defined_vars());
    }

    public function FileField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, $multiple = false, $accepts = [], null|int $min = null, null|int $max = null, null|int $minFiles = null, null|int $maxFiles = null, bool $showLabel = true, null|callable $widget = null, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, null|array $fileMimes = null, string $fileType = "file", string $uploadTo = 'upload', null|string $imageSize = null, null|string $oldFile = null, null|string $thumbnail = null, null|string $filename = null, null|string $thumbnailTo = null, null|string $thumbnailName = null, null|string $oldThumbnail = null, null|string $thumbnailSaveAs = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "file";

        return $this->createField("input", get_defined_vars());
    }

    public function ImageField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, bool $multiple = false, array $accepts = [], null|int $min = null, null|int $max = null, null|int $minFiles = null, null|int $maxFiles = null, bool $showLabel = true, null|callable $widget = null, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, string $uploadTo = 'upload', null|string $imageSize = null, null|string $oldFile = null, null|string $thumbnail = null, null|string $filename = null, null|string $thumbnailTo = null, null|string $thumbnailName = null, null|string $oldThumbnail = null, null|string $thumbnailSaveAs = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "file";
        $fileType = "image";

        $imageExtensions = FileManager::getImageExtensions(false);
        $fileMimes = count($accepts) ? $accepts : $imageExtensions;
        $accepts = array_map(fn ($extension) => ".{$extension}", $fileMimes);

        $props = get_defined_vars();
        unset($props['imageExtensions']);

        return $this->createField("input", $props);
    }

    public function IntegerField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, $min = null, $max = null, $step = false, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $placeholder = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "number";

        return $this->createField("input", get_defined_vars());
    }

    public function SelectField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, $options = [], $multiple = false, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        return $this->createField("select", get_defined_vars());
    }

    public function RadioField(bool $required = true, array $labelAttr = [], string $value = "", array $attr = [], null|string $label = null, $checked = false, bool $showLabel = true, null|callable $widget = null, bool $cache = true, $validate = null, array $validateRule = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $type = "radio";

        return $this->createField("input", get_defined_vars());
    }

    public function GroupField($labelAttr = [], $label = null, $fields = [], string $valueType = "all", $groundName = false, null|callable $widget = null, bool $showLabel = true, $validate = null, array $validateRule = [], array $applyRuleToFields = [], array $validateMessageRule = [], string|callable|null $validateMessageAttribute = null, null|int $minLength = null, null|int $maxLength = null, $ignore = false, null|string $id = null, null|string $saveAs = null, null|bool $readonly = null, null|bool $disabled = null, $default = null, null|callable $requiredIf = null, null|string $autocomplete = null, array $datalist = [], null|string $pattern = null, bool $translate = false)
    {
        $group = true;

        return $this->createField("groupField", get_defined_vars());
    }

    private function createField(string $type, array $props): Field
    {
        return new Field($props, $type);
    }
}
