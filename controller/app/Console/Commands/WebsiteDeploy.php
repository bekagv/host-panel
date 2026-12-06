<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Support\{Provisioning,Website};
class WebsiteDeploy extends Command {
 protected $signature='panel:website-deploy {action : queue, list, export, confirm or fail} {id? : Website ID for queue, job ID otherwise} {--ssl-expiry=}';
 protected $description='Manage administrator-approved development website deployment jobs';
 public function handle():int {
  $action=$this->argument('action');$id=filter_var($this->argument('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($action==='list'){$this->table(['ID','Website','Node','State'],DB::table('website_deployment_jobs')->orderByDesc('id')->limit(100)->get(['id','website_id','node_id','state'])->map(fn($v)=>(array)$v)->all());return 0;}
  if(!$id)return 1;
  try{return DB::transaction(function()use($action,$id){
   $job=$action==='queue'?null:DB::table('website_deployment_jobs')->lockForUpdate()->find($id);
   if($action!=='queue'&&!$job)throw new \RuntimeException('Job not found');
   $s=DB::table('hosting_websites')->lockForUpdate()->find($job?$job->website_id:$id);
   if(!$s||!$s->verified_at||Website::domain($s->domain)!==$s->domain)throw new \RuntimeException('Verified website required');
   if($action==='fail'){if(!in_array($job->state,['queued','exported']))throw new \RuntimeException('Job already closed');DB::table('website_deployment_jobs')->where('id',$id)->update(['state'=>'failed','note'=>'Administrator reported failure','updated_at'=>now()]);return 0;}
   $p=DB::table('account_provisioning')->where('user_id',$s->user_id)->first();$n=DB::table('hosting_nodes')->find($s->node_id);$h=$p?DB::table('placement_reservations')->find($p->reservation_id):null;
   if(!$p||$p->state!=='local_skeleton_confirmed'||$p->node_id!=$s->node_id||!$n||$n->revoked||$n->maintenance||!$h||$h->released_at||!Provisioning::matches(Provisioning::requirements($s->user_id),json_decode($h->resources,true)??[]))throw new \RuntimeException('Confirm account skeleton and allocation first');
   $m=['site_id'=>$s->id,'customer_id'=>$s->user_id,'node_id'=>$s->node_id,'domain'=>$s->domain,'php_version'=>$s->php_version,'ssl_request'=>$s->ssl_request,'primary'=>(int)DB::table('hosting_websites')->where('user_id',$s->user_id)->min('id')===(int)$s->id];
   if($action==='queue'){if(DB::table('website_deployment_jobs')->where('website_id',$s->id)->whereIn('state',['queued','exported'])->exists())throw new \RuntimeException('Open job already exists');$j=DB::table('website_deployment_jobs')->insertGetId(['website_id'=>$s->id,'node_id'=>$s->node_id,'state'=>'queued','manifest'=>json_encode($m),'created_at'=>now(),'updated_at'=>now()]);$this->line((string)$j);return 0;}
   if(!in_array($job->state,['queued','exported'])||json_decode($job->manifest,true)!=$m)throw new \RuntimeException('Closed or stale job; review and requeue');
   if($action==='export'){DB::table('website_deployment_jobs')->where('id',$id)->update(['state'=>'exported','updated_at'=>now()]);$this->line(json_encode($m+['job_id'=>$id],JSON_UNESCAPED_SLASHES));return 0;}
   if($action==='confirm'&&$job->state==='exported'){$expiry=$this->option('ssl-expiry');if($s->ssl_request==='requested'&&(!$expiry||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$expiry)||strtotime($expiry)<=time()||date('Y-m-d',strtotime($expiry))!==$expiry))throw new \RuntimeException('Verified certificate expiry required');if(!$this->confirm('Confirm local HTTP/PHP worker and requested TLS tests passed on assigned node?'))return 1;DB::table('website_deployment_jobs')->where('id',$id)->update(['state'=>'confirmed','updated_at'=>now()]);DB::table('hosting_websites')->where('id',$s->id)->update(['runtime_status'=>'dev_admin_verified','applied_php_version'=>$s->php_version,'activated_at'=>now(),'ssl_expires_at'=>$expiry?:null,'updated_at'=>now()]);DB::table('audit_events')->insert(['action'=>'website.deployment.confirmed','details'=>json_encode(['job_id'=>$id,'website_id'=>$s->id])]);return 0;}
   throw new \RuntimeException('Invalid action or state');
  },5);}catch(\RuntimeException $e){$this->error($e->getMessage());return 1;}
 }
}
