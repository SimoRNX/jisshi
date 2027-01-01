<?php
namespace App\Models\Concerns;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
trait BelongsToTenant {
 protected static function bootBelongsToTenant(): void {
  static::addGlobalScope('tenant', function (Builder $query): void {
   $tenantId=app(TenantContext::class)->id();
   if($tenantId!==null) $query->where($query->getModel()->getTable().'.tenant_id',$tenantId);
  });
  static::creating(function ($model): void {
   if(empty($model->tenant_id)) $model->tenant_id=app(TenantContext::class)->id();
  });
 }
 public function scopeForTenant(Builder $query,int $tenantId): Builder { return $query->withoutGlobalScope('tenant')->where($this->getTable().'.tenant_id',$tenantId); }
}
