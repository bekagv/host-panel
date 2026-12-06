<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('ip_inventory')) { if(!Schema::hasColumns('ip_inventory',['id','address','node_label','provider','interface','prefix','method','status','created_at','updated_at'])) throw new \RuntimeException('Existing ip_inventory schema requires manual review'); return; }
 Schema::create('ip_inventory',function(Blueprint $t){$t->id();$t->string('address',15)->unique();$t->string('node_label');$t->string('provider');$t->string('interface');$t->unsignedTinyInteger('prefix');$t->string('method');$t->string('status')->default('pending');$t->timestamps();});

 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
