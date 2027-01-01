<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class IdentityMfa extends Model { protected $table='identity_mfa'; protected $guarded=[]; public $timestamps=false; protected $primaryKey='identity_id'; public $incrementing=false; protected $hidden=['password_hash','secret_encrypted','token_hash','credential_id','public_key','payload_encrypted'];}
