<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ModuleRecord extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='module_records'; protected $guarded=[]; public $timestamps=false;  }
