<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('addon_products')) { if(!Schema::hasColumns('addon_products',['kind','units','monthly_cents','yearly_cents','max_quantity','enabled','created_at','updated_at'])) throw new \RuntimeException('Existing addon_products schema requires manual review'); return; }
 Schema::create('addon_products',function(Blueprint $t){$t->string('kind')->primary();$t->unsignedInteger('units');$t->unsignedInteger('monthly_cents');$t->unsignedInteger('yearly_cents');$t->unsignedInteger('max_quantity');$t->boolean('enabled')->default(true);$t->timestamps();});
 foreach(['ram'=>[2048,499,5988,8],'cpu'=>[1,399,4788,8],'ipv4'=>[1,499,5988,1]] as $kind=>$v)DB::table('addon_products')->insert(array_combine(['units','monthly_cents','yearly_cents','max_quantity'],$v)+['kind'=>$kind,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
