<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('hosting_nodes',function(Blueprint $t){$t->id();$t->string('name',100)->unique();$t->string('region',100)->nullable();$t->string('enrollment_hash',64)->nullable()->unique();$t->timestamp('enrollment_expires')->nullable();$t->string('agent_hash',64)->nullable()->unique();$t->timestamp('last_seen')->nullable();$t->boolean('maintenance')->default(false);$t->boolean('revoked')->default(false);$t->json('metrics')->nullable();$t->timestamps();});}
 public function down():void {Schema::dropIfExists('hosting_nodes');}
};
