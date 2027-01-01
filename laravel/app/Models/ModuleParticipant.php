<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ModuleParticipant extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='module_participants'; protected $guarded=[]; public $timestamps=false;  }
