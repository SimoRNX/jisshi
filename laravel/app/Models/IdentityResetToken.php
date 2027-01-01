<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class IdentityResetToken extends Model { protected $table='identity_reset_tokens'; protected $guarded=[]; public $timestamps=false;  }
