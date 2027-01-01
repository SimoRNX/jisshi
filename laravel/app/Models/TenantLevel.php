<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TenantLevel extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='tenant_levels'; protected $guarded=[]; public $timestamps=false; public $incrementing=false; }
