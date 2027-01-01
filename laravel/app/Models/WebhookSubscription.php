<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WebhookSubscription extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='webhook_subscriptions'; protected $guarded=[]; public $timestamps=false;  protected $hidden=['password_hash','secret_encrypted','token_hash','credential_id','public_key','payload_encrypted'];}
