<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AcademicYear extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='academic_years'; protected $guarded=[]; public $timestamps=false;  }
