<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('first_name');$t->string('last_name');$t->timestamp('email_verified_at')->nullable();$t->string('email')->unique();$t->string('password');$t->string('role')->default('customer');$t->text('totp_secret')->nullable();$t->unsignedBigInteger('totp_last')->nullable();$t->rememberToken();$t->timestamps();});
 Schema::create('sessions',function(Blueprint $t){$t->string('id')->primary();$t->foreignId('user_id')->nullable()->index();$t->string('ip_address',45)->nullable();$t->text('user_agent')->nullable();$t->longText('payload');$t->integer('last_activity')->index();});
 Schema::create('cache',function(Blueprint $t){$t->string('key')->primary();$t->mediumText('value');$t->integer('expiration');});
 Schema::create('cache_locks',function(Blueprint $t){$t->string('key')->primary();$t->string('owner');$t->integer('expiration');});
 Schema::create('audit_events',function(Blueprint $t){$t->id();$t->unsignedBigInteger('actor_id')->nullable()->index();$t->string('action');$t->json('details')->nullable();$t->timestamp('created_at')->useCurrent();});
 }
 public function down(): void {foreach(['audit_events','cache_locks','cache','sessions','users'] as $table) Schema::dropIfExists($table);}
};
