<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Support\{Website,Provisioning};
class WebsiteRuntime extends Command {
 protected $signature='panel:website-runtime {site : Website ID} {--confirm : Record verified local activation} {--ssl-expiry= : Verified certificate expiry in YYYY-MM-DD format}';
 protected $description='Review website activation manifest or record local administrator verification';
 public function handle():int {
  $id=filter_var($this->argument('site'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)return self::FAILURE;
  return DB::transaction(function()use($id){
   $s=DB::table('hosting_websites')->where('id',$id)->lockForUpdate()->first();
   if(!$s||!$s->verified_at){$this->error('Verified website required');return self::FAILURE;}
   $p=DB::table('account_provisioning')->where('user_id',$s->user_id)->first();$n=DB::table('hosting_nodes')->find($s->node_id);$h=$p?DB::table('placement_reservations')->find($p->reservation_id):null;
   if(!$p||$p->state!=='local_skeleton_confirmed'||$p->node_id!=$s->node_id||!$n||$n->revoked||$n->maintenance||!$h||$h->released_at||!Provisioning::matches(Provisioning::requirements($s->user_id),json_decode($h->resources,true)??[])){$this->error('Confirm local account and review allocation first');return self::FAILURE;}
   $this->line(json_encode(['site_id'=>$s->id,'customer_id'=>$s->user_id,'node'=>$n->name,'domain'=>$s->domain,'php_version'=>$s->php_version,'development_root'=>'/var/lib/hosting-development-sites/w'.$s->id.'/public','planned_customer_root'=>Website::root($s->user_id,$s->id,$s->domain,(int)DB::table('hosting_websites')->where('user_id',$s->user_id)->min('id')===(int)$s->id),'ssl_request'=>$s->ssl_request],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
   if(!$this->option('confirm'))return self::SUCCESS;
   $expiry=$this->option('ssl-expiry');if($expiry&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$expiry)||!strtotime($expiry)||date('Y-m-d',strtotime($expiry))!==$expiry||strtotime($expiry)<=time())){$this->error('Invalid future expiry date');return self::FAILURE;}
   if(!$this->confirm('Have you tested the current PHP version, HTTP routing, account isolation and any claimed TLS certificate locally?'))return self::FAILURE;
   DB::table('hosting_websites')->where('id',$id)->update(['runtime_status'=>'dev_admin_verified','applied_php_version'=>$s->php_version,'activated_at'=>now(),'ssl_expires_at'=>$expiry,'updated_at'=>now()]);
   DB::table('audit_events')->insert(['action'=>'website.local_activation_attested','details'=>json_encode(['website_id'=>$id,'php_version'=>$s->php_version,'ssl_expiry'=>$expiry])]);return self::SUCCESS;
  },5);
 }
}
