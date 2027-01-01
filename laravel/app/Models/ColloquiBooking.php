<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ColloquiBooking extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='colloqui_bookings'; protected $guarded=[]; public $timestamps=false;  }
