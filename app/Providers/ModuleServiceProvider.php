<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (['Identity', 'Shipping', 'Catalog', 'Inventory', 'Cart', 'Orders', 'Content', 'Marketing'] as $module) {
            $path = app_path('Modules/'.$module.'/Database/Migrations');
            if (is_dir($path)) {
                $this->loadMigrationsFrom($path);
            }
        }
    }
}
