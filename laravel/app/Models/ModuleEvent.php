<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ModuleEvent extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='module_events'; protected $guarded=[]; public $timestamps=false;  }
