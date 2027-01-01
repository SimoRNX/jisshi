<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EntityHistory extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='entity_history'; protected $guarded=[]; public $timestamps=false;  }
