<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Campus extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='campuses'; protected $guarded=[]; public $timestamps=false;  }
