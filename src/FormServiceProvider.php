<?php

namespace Formcraft;

use Formcraft\Console\Commands\MakeFormCommand;
use Formcraft\Console\Commands\MakeThemeCommand;
use Illuminate\Support\ServiceProvider;

class FormServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeFormCommand::class,
                MakeThemeCommand::class,
            ]);
        }
    }
}
