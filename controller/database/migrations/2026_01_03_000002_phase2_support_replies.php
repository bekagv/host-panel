<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('support_replies')) { if(!Schema::hasColumns('support_replies',['id','ticket_id','user_id','body','internal','created_at','updated_at'])) throw new \RuntimeException('Existing support_replies schema requires manual review'); return; }
 Schema::create('support_replies',function(Blueprint $t){$t->id();$t->foreignId('ticket_id')->constrained('support_tickets');$t->foreignId('user_id')->constrained();$t->text('body');$t->boolean('internal')->default(false);$t->timestamps();});

 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
