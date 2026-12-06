<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('support_tickets')) { if(!Schema::hasColumns('support_tickets',['id','user_id','category','issue','subject','resource','restore_point','impact','description','status','created_at','updated_at'])) throw new \RuntimeException('Existing support_tickets schema requires manual review'); return; }
 Schema::create('support_tickets',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->string('category');$t->string('issue');$t->string('subject');$t->string('resource')->nullable();$t->string('restore_point')->nullable();$t->string('impact');$t->text('description');$t->string('status')->default('open');$t->timestamps();});

 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
