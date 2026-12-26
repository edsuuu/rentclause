<?php

declare(strict_types=1);

namespace App\Providers;

use App\Gateways\Asaas\AsaasGateway;
use App\Gateways\FakeGateway;
use App\Gateways\PaymentGateway;
use App\Models\Charge;
use App\Models\Document;
use App\Models\Inspection;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Receipt;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => match (config('rentclause.payment.provider')) {
            'fake' => new FakeGateway,
            'asaas' => $this->app->make(AsaasGateway::class),
            default => throw new LogicException('PAYMENT_PROVIDER desconhecido.'),
        });
    }

    /**
     * Route::view() não tem assinatura de onde tirar o modelo, e o middleware "can" precisa dele: por isso
     * os Route::model().
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Route::model('lease', Lease::class);
        Route::model('receipt', Receipt::class);
        Route::model('document', Document::class);
        Route::model('property', Property::class);
        Route::model('invitation', Invitation::class);
        Route::model('charge', Charge::class);
        Route::model('inspection', Inspection::class);
        Route::model('maintenanceRequest', MaintenanceRequest::class);

        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute((int) config('rentclause.payment.webhooks_per_minute'))->by((string) $request->ip()));
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(60)->by($token instanceof PersonalAccessToken ? "token:{$token->id}" : "ip:{$request->ip()}");
        });
        RateLimiter::for('api-login', fn (Request $request): array => self::loginLimits($request));
        RateLimiter::for('login', fn (Request $request): array => self::loginLimits($request));
    }

    /**
     * Cinco por conta contra quem insiste numa senha, e trinta por endereço contra quem troca de conta a cada
     * tentativa.
     *
     * @return array<int, Limit>
     */
    private static function loginLimits(Request $request): array
    {
        $email = is_string($request->input('email')) ? mb_strtolower(mb_trim($request->input('email'))) : '';

        return [
            Limit::perMinute(5)->by("{$email}|{$request->ip()}"),
            Limit::perMinute(30)->by("login|{$request->ip()}"),
        ];
    }
}
