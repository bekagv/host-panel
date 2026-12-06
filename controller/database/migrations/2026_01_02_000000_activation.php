<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 Schema::create('hosting_tiers',function(Blueprint $t){$t->unsignedInteger('level')->primary();$t->unsignedInteger('websites');$t->unsignedInteger('disk_gb');$t->unsignedInteger('bandwidth_gb');$t->unsignedInteger('cpu');$t->unsignedInteger('ram_mb');$t->unsignedInteger('databases');$t->unsignedInteger('mailboxes');});
 foreach([[1,1,5,100,1,1024,5,5],[2,3,15,250,2,2048,15,15],[3,5,30,500,2,3072,30,30],[4,10,60,1000,3,4096,60,60],[5,20,100,2000,4,6144,100,100]] as $v) DB::table('hosting_tiers')->insert(array_combine(['level','websites','disk_gb','bandwidth_gb','cpu','ram_mb','databases','mailboxes'],$v));
 Schema::create('activation_batches',function(Blueprint $t){$t->id();$t->string('label');$t->unsignedInteger('quantity');$t->timestamps();});
 Schema::create('activation_codes',function(Blueprint $t){$t->id();$t->foreignId('batch_id')->constrained('activation_batches');$t->string('digest',64)->unique();$t->string('suffix',8);$t->string('status')->default('unused');$t->foreignId('user_id')->nullable()->constrained();$t->timestamp('redeemed_at')->nullable();$t->timestamp('revoked_at')->nullable();$t->timestamps();});
 Schema::create('hosting_accounts',function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained();$t->unsignedInteger('tier')->default(0);$t->string('status')->default('pending');$t->timestamps();});
 Schema::create('password_reset_tokens',function(Blueprint $t){$t->string('email')->primary();$t->string('token');$t->timestamp('created_at')->nullable();});
 }
 public function down():void{foreach(['password_reset_tokens','hosting_accounts','activation_codes','activation_batches','hosting_tiers'] as $t)Schema::dropIfExists($t);}
};
