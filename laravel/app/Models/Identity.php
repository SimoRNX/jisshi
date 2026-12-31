<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Identity extends Model { protected $guarded=[]; protected $hidden=['password_hash']; public function memberships(): HasMany { return $this->hasMany(Membership::class); } }
