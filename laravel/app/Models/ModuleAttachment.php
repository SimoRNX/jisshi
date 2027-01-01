<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ModuleAttachment extends Model { use \App\Models\Concerns\BelongsToTenant; protected $table='module_attachments'; protected $guarded=[]; public $timestamps=false;  }
