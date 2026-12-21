<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // @v('/css/site.css') → /css/site.css?v=1765900000 (cambia solo cuando cambia el archivo)
        Blade::directive('v', fn ($ruta) => "<?php echo e(\\App\\Support\\Pwa::asset({$ruta})); ?>");
    }
}
