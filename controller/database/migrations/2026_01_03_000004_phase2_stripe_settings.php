<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('stripe_settings')) { if(!Schema::hasColumns('stripe_settings',['mode','publishable','secret','webhook','created_at','updated_at'])) throw new \RuntimeException('Existing stripe_settings schema requires manual review'); return; }
 Schema::create('stripe_settings',function(Blueprint $t){$t->string('mode')->primary();$t->text('publishable')->nullable();$t->text('secret')->nullable();$t->text('webhook')->nullable();$t->timestamps();});
 foreach(['test','live'] as $mode) DB::table('stripe_settings')->insert(['mode'=>$mode,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
