<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Membership extends Model { protected $guarded=[]; public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); } public function identity(): BelongsTo { return $this->belongsTo(Identity::class); } }
