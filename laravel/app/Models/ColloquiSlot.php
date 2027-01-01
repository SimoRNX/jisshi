<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ColloquiSlot extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='colloqui_slots'; protected $guarded=[]; public $timestamps=false;  }
