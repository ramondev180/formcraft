<?php

namespace Formcraft\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Generates a form class in the consuming application (not inside the
 * package itself) that extends Formcraft\FormProcessor.
 *
 * php artisan make:form RegistrationForm
 * php artisan make:form RegistrationForm --fields="name:char,email:email,password:password"
 * php artisan make:form RegistrationForm --fields="name:char,email:email" --theme=BootstrapTheme
 * php artisan make:form Signup/AccountStep --path=Forms/Signup
 */
class MakeFormCommand extends Command
{
    protected $signature = 'make:form
        {name : The class name, e.g. RegistrationForm}
        {--fields= : Comma-separated field definitions, e.g. "name:char,email:email,age:integer"}
        {--theme= : Theme class to use as this form\'s default (e.g. BootstrapTheme, TailwindTheme, or your own FQCN)}
        {--path=Forms : Where under app/ to put the class}
        {--namespace= : Override the namespace (defaults from --path)}
        {--force : Overwrite the file if it already exists}';

    protected $description = 'Create a new form class for the Formcraft package';

    private array $fieldTypeMap = [
        'char' => 'CharField',
        'text' => 'CharField',
        'email' => 'EmailField',
        'password' => 'PasswordField',
        'integer' => 'IntegerField',
        'int' => 'IntegerField',
        'number' => 'IntegerField',
        'date' => 'DateField',
        'checkbox' => 'CheckBoxField',
        'radio' => 'RadioField',
        'textarea' => 'TextareaField',
        'select' => 'SelectField',
        'file' => 'FileField',
        'image' => 'ImageField',
        'group' => 'GroupField',
    ];

    public function handle(): int
    {
        $rawName = trim($this->argument('name'), '/\\');
        $name = Str::studly(class_basename($rawName));
        $subPath = trim(Str::beforeLast($rawName, '/'), '/');
        $subPath = $subPath === $rawName ? '' : $subPath; // no directory segment given

        $relativePath = trim($this->option('path'), '/') . ($subPath ? "/{$subPath}" : '');
        $namespace = $this->option('namespace')
            ?: 'App\\' . str_replace('/', '\\', $relativePath);

        $directory = app_path($relativePath);
        $filePath = "{$directory}/{$name}.php";

        if (File::exists($filePath) && ! $this->option('force')) {
            $this->error("Already exists: {$filePath} (use --force to overwrite)");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($directory);

        [$themeUse, $themeMethod] = $this->buildThemeParts($this->option('theme'));

        $stub = strtr($this->stub(), [
            '__NAMESPACE__' => $namespace,
            '__CLASS__' => $name,
            '__THEME_USE__' => $themeUse,
            '__THEME_METHOD__' => $themeMethod,
            '__FIELDS__' => rtrim($this->buildFieldsCode($this->option('fields')), "\n"),
        ]);

        File::put($filePath, $stub);

        $this->info("Form created: {$filePath}");
        $this->line("Namespace: {$namespace}\\{$name}");

        return self::SUCCESS;
    }

    private function buildFieldsCode(?string $fieldsOption): string
    {
        if (! $fieldsOption) {
            return "            'name' => \$f->CharField(),\n";
        }

        $lines = '';

        foreach (explode(',', $fieldsOption) as $definition) {
            $definition = trim($definition);
            if ($definition === '') {
                continue;
            }

            [$fieldName, $type] = array_pad(explode(':', $definition, 2), 2, 'char');
            $fieldName = trim($fieldName);
            $type = strtolower(trim($type));
            $method = $this->fieldTypeMap[$type] ?? 'CharField';
            $label = Str::title(str_replace(['_', '-'], ' ', $fieldName));

            $lines .= "            '{$fieldName}' => \$f->{$method}(label: '{$label}'),\n";
        }

        return $lines ?: "            'name' => \$f->CharField(),\n";
    }

    /** @return array{0: string, 1: string} [useStatements, defaultThemeMethod] */
    private function buildThemeParts(?string $theme): array
    {
        if (! $theme) {
            return ['', ''];
        }

        $themeClass = str_contains($theme, '\\')
            ? ltrim($theme, '\\')
            : "Formcraft\\Support\\{$theme}";

        $shortName = class_basename($themeClass);

        $use = "use Formcraft\\Support\\FormTheme;\nuse {$themeClass};\n";

        $method = <<<PHP


    protected function defaultTheme(): FormTheme
    {
        return new {$shortName}();
    }

PHP;

        return [$use, $method];
    }

    private function stub(): string
    {
        return <<<'PHP'
<?php

namespace __NAMESPACE__;

use Formcraft\FormFields;
use Formcraft\FormProcessor;
use Formcraft\LaravelFormTemplate;
__THEME_USE__
class __CLASS__ extends FormProcessor
{
__THEME_METHOD__
    public function setFields(): LaravelFormTemplate
    {
        return new LaravelFormTemplate(fn (FormFields $f) => [
__FIELDS__
        ]);
    }
}

PHP;
    }
}
