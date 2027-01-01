<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Justification extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='justifications'; protected $guarded=[]; public $timestamps=false;  }
