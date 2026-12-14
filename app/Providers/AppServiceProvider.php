<?php

namespace App\Providers;

use App\Models\Invoice;
use App\Models\Order;
use App\Observers\AuditObserver;
use App\Policies\InvoicePolicy;
use App\Policies\OrderPolicy;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();

        foreach (array_keys(AuditObserver::TRACKED) as $model) {
            $model::observe(AuditObserver::class);
        }

        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);

        // Per token (or user): reads are generous, order writes are not.
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute((int) config('wholesale.rate.api', 600))->by($this->limiterKey($r)));
        RateLimiter::for('orders', fn (Request $r) => Limit::perMinute((int) config('wholesale.rate.orders', 120))->by($this->limiterKey($r)));

        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->info->title = 'Wholesale Orders API';
                $openApi->servers = [new Server('/api')];
                $openApi->secure(SecurityScheme::http('bearer'));
            });

        Gate::define('viewApiDocs', fn ($user = null) => true);
    }

    private function limiterKey(Request $r): string
    {
        $user = $r->user();
        if ($user === null) {
            return 'ip:'.$r->ip();
        }
        // A transient token (session or tests) has no id: fall back to the user.
        $tokenId = data_get($user->currentAccessToken(), 'id');

        return $tokenId !== null ? 'token:'.$tokenId : 'user:'.$user->id;
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Lazy loading and silently dropped attributes fail loudly outside production.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
