<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Tenant extends Model { protected $table='tenants'; protected $guarded=[]; public $timestamps=false;  
 public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Membership::class); }
}
