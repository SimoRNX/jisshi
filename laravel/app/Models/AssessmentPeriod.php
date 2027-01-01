<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentPeriod extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='assessment_periods'; protected $guarded=[]; public $timestamps=false;  }
