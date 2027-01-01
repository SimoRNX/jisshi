<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Invitation extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='invitations'; protected $guarded=[]; public $timestamps=false;  }
