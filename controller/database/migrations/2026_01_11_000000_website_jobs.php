<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('website_deployment_jobs',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained('hosting_websites');$t->foreignId('node_id')->constrained('hosting_nodes');$t->string('state',24)->default('queued');$t->json('manifest');$t->text('note')->nullable();$t->timestamps();$t->index(['node_id','state']);});}
 public function down():void {throw new RuntimeException('Deployment history requires reviewed recovery');}
};
