<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (DB::connection()->getDriverName() === 'mysql') {
   $config = function_exists('config') && is_array(jisshi_config()) ? jisshi_config() : [
    'db_host'=>env('DB_HOST','127.0.0.1'),'db_port'=>(int)env('DB_PORT',3306),'db_name'=>env('DB_DATABASE','jisshi'),
    'db_user'=>env('DB_USERNAME','jisshi'),'db_pass'=>env('DB_PASSWORD',''),'db_prefix'=>env('DB_PREFIX','jisshi_'),
    'app_key'=>env('APP_KEY',''),'cron_token'=>'','cron_mode'=>'none',
   ];
   $pdo = DB::connection()->getPdo();
   create_schema($pdo,$config);
   migrate_schema($pdo,$config);
  } else {
   if(!Schema::hasTable('identities')) Schema::create('identities',function(Blueprint $t){$t->id();$t->string('email')->unique();$t->string('password_hash');$t->string('name');$t->string('status')->default('active');$t->boolean('is_demo')->default(false);$t->dateTime('created_at')->nullable();$t->dateTime('updated_at')->nullable();});
   if(!Schema::hasTable('tenants')) Schema::create('tenants',function(Blueprint $t){$t->id();$t->string('name');$t->string('code')->unique();$t->string('type')->default('statale');$t->string('status')->default('active');$t->boolean('is_demo')->default(false);$t->dateTime('created_at')->nullable();$t->dateTime('updated_at')->nullable();});
   if(!Schema::hasTable('memberships')) Schema::create('memberships',function(Blueprint $t){$t->id();$t->unsignedBigInteger('identity_id');$t->unsignedBigInteger('tenant_id');$t->unsignedBigInteger('campus_id')->default(0);$t->string('role');$t->string('status')->default('active');$t->dateTime('created_at')->nullable();$t->dateTime('updated_at')->nullable();});
  }
  if(!Schema::hasTable('sessions')) Schema::create('sessions',function(Blueprint $t){$t->string('id')->primary();$t->unsignedBigInteger('user_id')->nullable()->index();$t->string('ip_address',45)->nullable();$t->text('user_agent')->nullable();$t->longText('payload');$t->integer('last_activity')->index();});
  if(!Schema::hasTable('cache')) Schema::create('cache',function(Blueprint $t){$t->string('key')->primary();$t->mediumText('value');$t->integer('expiration');});
  if(!Schema::hasTable('cache_locks')) Schema::create('cache_locks',function(Blueprint $t){$t->string('key')->primary();$t->string('owner');$t->integer('expiration');});
  if(!Schema::hasTable('laravel_jobs')) Schema::create('laravel_jobs',function(Blueprint $t){$t->id();$t->string('queue')->index();$t->longText('payload');$t->unsignedTinyInteger('attempts');$t->unsignedInteger('reserved_at')->nullable();$t->unsignedInteger('available_at');$t->unsignedInteger('created_at');});
  if(!Schema::hasTable('job_batches')) Schema::create('job_batches',function(Blueprint $t){$t->string('id')->primary();$t->string('name');$t->integer('total_jobs');$t->integer('pending_jobs');$t->integer('failed_jobs');$t->longText('failed_job_ids');$t->mediumText('options')->nullable();$t->integer('cancelled_at')->nullable();$t->integer('created_at');$t->integer('finished_at')->nullable();});
  if(!Schema::hasTable('failed_jobs')) Schema::create('failed_jobs',function(Blueprint $t){$t->id();$t->string('uuid')->unique();$t->text('connection');$t->text('queue');$t->longText('payload');$t->longText('exception');$t->timestamp('failed_at')->useCurrent();});
 }
 public function down(): void {
  // Baseline di adozione: mai distruggere dati scolastici in rollback.
 }
};
