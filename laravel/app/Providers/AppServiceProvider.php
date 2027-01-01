<?php
namespace App\Providers;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider {
 public function register(): void { $this->app->singleton(TenantContext::class); }
 public function boot(): void {
  Gate::define('tenant-access', fn ($identity,int $tenantId): bool => $identity->memberships()->where('tenant_id',$tenantId)->where('status','active')->exists());
 }
}
