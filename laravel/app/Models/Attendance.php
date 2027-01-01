<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Attendance extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='attendance'; protected $guarded=[]; public $timestamps=false;  }
