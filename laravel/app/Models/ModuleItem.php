<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ModuleItem extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='module_items'; protected $guarded=[]; public $timestamps=false;  }
