<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SchoolClass extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='classes'; protected $guarded=[]; public $timestamps=false;  }
