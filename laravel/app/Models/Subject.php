<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Subject extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='subjects'; protected $guarded=[]; public $timestamps=false;  }
