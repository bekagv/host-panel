<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('hosting_websites',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->foreignId('node_id')->constrained('hosting_nodes');$t->string('domain',253)->unique();$t->string('php_version',3);$t->string('verification_token',64);$t->timestamp('verified_at')->nullable();$t->string('ssl_request',20)->default('none');$t->timestamps();});}
 public function down():void {throw new \RuntimeException('Website records require reviewed recovery');}
};
