<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Membership extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='memberships'; protected $guarded=[]; public $timestamps=false;  
 public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Tenant::class); }
 public function identity(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Identity::class); }
}
