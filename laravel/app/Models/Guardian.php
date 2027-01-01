<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Guardian extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='guardians'; protected $guarded=[]; public $timestamps=false;  }
