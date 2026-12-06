<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('hosting_websites',function(Blueprint $t){$t->string('runtime_status',32)->default('not_configured');$t->string('applied_php_version',3)->nullable();$t->timestamp('activated_at')->nullable();$t->timestamp('ssl_expires_at')->nullable();});}
 public function down():void {throw new \RuntimeException('Runtime records require reviewed recovery');}
};
