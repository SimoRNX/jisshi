<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Student extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='students'; protected $guarded=[]; public $timestamps=false;  }
