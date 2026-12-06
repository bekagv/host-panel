<?php
namespace App\Console\Commands;
use App\Support\Provisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
class PlanProvisioning extends Command {
 protected $signature='panel:plan-provisioning';protected $description='Plan initial customer provisioning without remote execution';
 public function handle():int {
 DB::table('hosting_accounts as a')->join('users as u','u.id','=','a.user_id')->where('u.role','customer')->whereNotNull('u.email_verified_at')->where('a.tier','>',0)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('account_provisioning as p')->whereColumn('p.user_id','a.user_id'))->select('a.id','a.user_id')->chunkById(100,function($rows){foreach($rows as $r){$this->line($r->user_id.': '.Provisioning::plan($r->user_id));}},'a.id','id');return self::SUCCESS;
 }
}
