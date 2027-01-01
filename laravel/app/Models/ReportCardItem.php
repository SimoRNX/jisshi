<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReportCardItem extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='report_card_items'; protected $guarded=[]; public $timestamps=false;  }
