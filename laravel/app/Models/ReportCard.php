<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReportCard extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='report_cards'; protected $guarded=[]; public $timestamps=false;  }
