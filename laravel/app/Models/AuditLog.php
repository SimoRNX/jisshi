<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='audit'; protected $guarded=[]; public $timestamps=false;  }
