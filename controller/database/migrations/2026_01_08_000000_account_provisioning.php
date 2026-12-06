<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
 Schema::create('account_provisioning',function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained();$t->foreignId('reservation_id')->unique()->constrained('placement_reservations');$t->foreignId('node_id')->constrained('hosting_nodes');$t->string('state',32)->default('awaiting_local_setup');$t->timestamp('confirmed_at')->nullable();$t->timestamps();});
 }
 public function down():void {throw new \RuntimeException('Provisioning records require reviewed recovery');}
};
