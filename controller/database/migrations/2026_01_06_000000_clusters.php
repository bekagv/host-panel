<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
 if(!Schema::hasTable('hosting_clusters')) Schema::create('hosting_clusters',function(Blueprint $t){$t->id();$t->string('name',100)->unique();$t->string('region',100);$t->boolean('enabled')->default(true);$t->timestamps();});
 if(!Schema::hasTable('node_capacity_profiles')) Schema::create('node_capacity_profiles',function(Blueprint $t){$t->foreignId('node_id')->primary()->constrained('hosting_nodes');$t->foreignId('cluster_id')->nullable()->constrained('hosting_clusters');$t->boolean('draining')->default(true);$t->unsignedInteger('max_accounts');$t->unsignedInteger('max_websites');$t->unsignedInteger('cpu_limit');$t->unsignedInteger('ram_limit_mb');$t->unsignedInteger('disk_limit_gb');$t->unsignedInteger('reserve_cpu');$t->unsignedInteger('reserve_ram_mb');$t->unsignedInteger('reserve_disk_gb');$t->unsignedInteger('allocated_accounts');$t->unsignedInteger('allocated_websites');$t->unsignedInteger('allocated_cpu');$t->unsignedInteger('allocated_ram_mb');$t->unsignedInteger('allocated_disk_gb');$t->timestamps();});
 }
 public function down():void {throw new \RuntimeException('Cluster rollback requires reviewed recovery');}
};
