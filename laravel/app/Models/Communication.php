<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Communication extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='communications'; protected $guarded=[]; public $timestamps=false;  }
