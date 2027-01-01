<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SchoolProfile extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='school_profiles'; protected $guarded=[]; public $timestamps=false;  }
