<?php

namespace App\Providers;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Blade::directive('pesos', fn (string $expresion) => "<?php echo e(\\App\\Support\\Formato::pesos({$expresion})); ?>");

        View::composer('layouts.app', function ($view) {
            $view->with('enHabilitacion', filled(Configuracion::actual()->test_set_id));
        });
    }
}
