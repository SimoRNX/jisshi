<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Person extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='people'; protected $guarded=[]; public $timestamps=false;  }
