<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('placement_reservations',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->foreignId('active_user_id')->nullable()->unique()->constrained('users');$t->foreignId('node_id')->constrained('hosting_nodes');$t->unsignedInteger('tier');$t->json('resources');$t->unsignedInteger('score');$t->timestamp('released_at')->nullable();$t->timestamps();$t->index(['node_id','released_at']);});
 }
 public function down():void {throw new \RuntimeException('Placement history requires reviewed recovery');}
};
