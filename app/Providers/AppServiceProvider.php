<?php

namespace App\Providers;

use App\Auth\JwtGuard;
use App\Models\User;
use App\Services\Jwt\AuthSessionService;
use App\Services\Jwt\JwtDecoder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\ImageManager;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImageManager::class, fn () => ImageManager::gd());
    }

    public function boot(): void
    {
        // Listas como array puro, sem "data" em volta (seção 21.3)
        JsonResource::withoutWrapping();

        Gate::define('admin', fn (User $user) => $user->isAdmin());

        // Fora do ambiente local, a documentação da API (Scramble) só abre com API_DOCS_ENABLED=true
        Gate::define('viewApiDocs', fn (?User $user) => config('dommus.api_docs_enabled'));

        // Guard "jwt": token de acesso assinado + sessão ativa (docs/PLANO-JWT.md, seção 6)
        Auth::extend('jwt', function ($app, string $name, array $config) {
            $guard = new JwtGuard(
                Auth::createUserProvider($config['provider']),
                $app['request'],
                $app->make(JwtDecoder::class),
                $app->make(AuthSessionService::class),
            );

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });

        $this->configureRateLimiting();

        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer', 'JWT'));
        });
    }

    /**
     * Limites da seção 12.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('refresh', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('leads', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('views', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        // Alto de propósito: com o CGNAT das operadoras, muita gente divide o mesmo IP (seção 10)
        RateLimiter::for('presence', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
