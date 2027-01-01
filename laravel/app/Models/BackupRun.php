<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BackupRun extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='backup_runs'; protected $guarded=[]; public $timestamps=false;  }
