<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class Identity extends Authenticatable { protected $table='identities'; protected $guarded=[]; public $timestamps=false;  protected $hidden=['password_hash','secret_encrypted','token_hash','credential_id','public_key','payload_encrypted'];
 public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Membership::class); }
 public function getAuthPassword(): string { return (string)$this->password_hash; }
 public function getAuthPasswordName(): string { return 'password_hash'; }
}
