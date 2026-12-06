<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
 if(Schema::hasTable('support_categories')) { if(!Schema::hasColumns('support_categories',['id','name','issues','enabled','created_at','updated_at'])) throw new \RuntimeException('Existing support_categories schema requires manual review'); return; }
 Schema::create('support_categories',function(Blueprint $t){$t->id();$t->string('name')->unique();$t->json('issues');$t->boolean('enabled')->default(true);$t->timestamps();});
 foreach(['Website Hosting'=>['Offline','Slow performance','HTTP error'],'Backup & Restoration'=>['Complete account','Website','Files','Database','Email'],'Domains & DNS'=>['DNS records','Nameservers'],'SSL Certificates'=>['Installation','Expiration','HTTPS error'],'Email Hosting'=>['Sending','Receiving','Webmail'],'Databases'=>['Connection','Import','Export'],'File Manager & FTP'=>['Permissions','Upload','Connection'],'PHP & Applications'=>['PHP version','Extensions','Application error'],'Resource Limits'=>['CPU','RAM','Storage','Bandwidth'],'Billing & Activation'=>['Code issue','Tier upgrade','Storage expansion','Refund'],'Account & Security'=>['Password','Authenticator','Account access'],'Other Issues'=>['General request']] as $name=>$issues) DB::table('support_categories')->insert(['name'=>$name,'issues'=>json_encode($issues),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down():void { throw new \RuntimeException('Commercial rollback requires a reviewed database recovery plan'); }
};
