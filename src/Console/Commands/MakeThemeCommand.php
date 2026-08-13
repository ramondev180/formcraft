<?php

namespace Formcraft\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Generates a theme class in the consuming application (not inside the
 * package itself) that implements Formcraft\Support\FormTheme.
 *
 * php artisan make:theme Card
 * php artisan make:theme MyCompanyTheme --path=Themes
 */
class MakeThemeCommand extends Command
{
    protected $signature = 'make:theme
        {name : The class name, e.g. Card (becomes CardTheme) or CardTheme}
        {--path=Themes : Where under app/ to put the class}
        {--namespace= : Override the namespace (defaults from --path)}
        {--force : Overwrite the file if it already exists}';

    protected $description = 'Create a new FormTheme class for the Formcraft package';

    public function handle(): int
    {
        $name = Str::studly($this->argument('name'));
        if (! Str::endsWith($name, 'Theme')) {
            $name .= 'Theme';
        }

        $relativePath = trim($this->option('path'), '/');
        $namespace = $this->option('namespace')
            ?: 'App\\' . str_replace('/', '\\', $relativePath);

        $directory = app_path($relativePath);
        $filePath = "{$directory}/{$name}.php";

        if (File::exists($filePath) && ! $this->option('force')) {
            $this->error("Already exists: {$filePath} (use --force to overwrite)");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($directory);

        $stub = strtr($this->stub(), [
            '__NAMESPACE__' => $namespace,
            '__CLASS__' => $name,
        ]);

        File::put($filePath, $stub);

        $this->info("Theme created: {$filePath}");
        $this->line("Use it with: \$form->setTheme(new \\{$namespace}\\{$name}());");
        $this->line("Or make it a form's default by overriding defaultTheme() to return new \\{$namespace}\\{$name}().");

        return self::SUCCESS;
    }

    private function stub(): string
    {
        return <<<'PHP'
<?php

namespace __NAMESPACE__;

use Formcraft\Support\FormTheme;
use Formcraft\ObjectClass;

class __CLASS__ implements FormTheme
{
    /**
     * CSS class(es) merged into the rendered <input>/<textarea>/<select>.
     *
     * $renderType is one of: "input", "textarea", "select", "groupField".
     * For "input", $props['type'] is the HTML input type ("text",
     * "email", "checkbox", "radio", "password", "number", "date",
     * "file", ...), so checkboxes/radios can be styled differently
     * from text-like inputs.
     */
    public function inputClasses(string $renderType, array $props): string
    {
        if ($renderType === 'groupField') {
            return '';
        }

        if ($renderType === 'input' && in_array($props['type'] ?? null, ['checkbox', 'radio'], true)) {
            return '';
        }

        return '';
    }

    /**
     * CSS class(es) merged into the <label>/<legend>.
     */
    public function labelClasses(string $renderType, array $props): string
    {
        return '';
    }

    /**
     * Wrap a field's compiled label/input/errors into its final HTML.
     * $fields->label / ->input are already-rendered HTML strings (with
     * the classes above baked in); $fields->errors is a Collection of
     * this field's validation error messages.
     */
    public function render(string $name, ObjectClass $fields, array $props, string $renderType): string
    {
        $wrapperTag = ($props['group'] ?? false) ? 'fieldset' : 'div';

        $errorHtml = '';
        foreach ($fields->errors->all() as $error) {
            $errorHtml .= "<p>{$error}</p>";
        }

        return "<{$wrapperTag}>{$fields->label}{$fields->input}{$errorHtml}</{$wrapperTag}>";
    }
}

PHP;
    }
}
