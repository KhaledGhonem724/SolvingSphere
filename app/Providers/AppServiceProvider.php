<?php

namespace App\Providers;

use App\Models\Group;
use App\Services\Arena\CppCompiler;
use App\Services\Arena\CSharpCompiler;
use App\Services\Arena\JavaCompiler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    protected $policies = [
        \App\Models\Sheet::class => \App\Policies\SheetPolicy::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // They stay started from one solution to the next
        $this->app->singleton(CppCompiler::class);
        $this->app->singleton(CSharpCompiler::class);
        $this->app->singleton(JavaCompiler::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // PHP on Windows ships without a certificate list, so HTTPS calls use the system's own
        if (PHP_OS_FAMILY === 'Windows') {
            Http::globalOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        // The pages of a contest take no group, as a contest of the whole site has none. The rules of the routes still need it.
        Route::bind('group', fn (string $value, RoutingRoute $route) => (new Group)->resolveRouteBinding($value, $route->bindingFieldFor('group'))
            ?? throw (new ModelNotFoundException)->setModel(Group::class, [$value]));
    }

}
