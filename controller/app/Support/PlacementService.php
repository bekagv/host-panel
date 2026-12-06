<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class PlacementService {
 public function choose(array $v, ?int $actor):array {return DB::transaction(function()use($actor,$v){
  // Lock the customer, then all clusters and nodes in stable order. Capacity edits also lock their node.
  $u=User::where('email',strtolower(trim($v['email'])))->where('role','customer')->lockForUpdate()->first();abort_unless($u&&$u->hasVerifiedEmail(),422,'Verified customer required');
  $existing=DB::table('placement_reservations')->where('active_user_id',$u->id)->first();abort_if($existing,409,'Customer already has an active reservation; release it before recalculating.');
  $count=DB::table('activation_codes')->where('user_id',$u->id)->where('status','redeemed')->count();abort_if(!$count,422,'Customer has no active lifetime entitlement');
  $tier=DB::table('hosting_tiers')->where('level',min(5,$count))->lockForUpdate()->first();abort_unless($tier,422,'Tier missing');
  $need=['accounts'=>1,'websites'=>(int)$tier->websites,'cpu'=>(int)$tier->cpu,'ram_mb'=>(int)$tier->ram_mb,'disk_gb'=>(int)$tier->disk_gb+max(0,$count-5)*50];
  $clusters=DB::table('hosting_clusters')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
  $nodes=DB::table('hosting_nodes')->orderBy('id')->lockForUpdate()->get();
  $profiles=DB::table('node_capacity_profiles')->orderBy('node_id')->lockForUpdate()->get()->keyBy('node_id');
  $holds=DB::table('placement_reservations')->whereNull('released_at')->lockForUpdate()->get()->groupBy('node_id');
  $ranked=[];foreach($nodes as $n){$p=$profiles->get($n->id);$c=$p?$clusters->get($p->cluster_id):null;
   if($p)$p=Placement::effective($p,($holds->get($n->id)??collect())->map(fn($h)=>json_decode($h->resources,true,512,JSON_THROW_ON_ERROR)));
   $m=json_decode($n->metrics??'null',true)?:[];$e=Placement::rank($n,$p,$c,$m,$need,time(),(int)($v['load_weight']??60));
   if(!empty($v['cluster_id'])&&(int)($c->id??0)!==(int)$v['cluster_id']){$e['eligible']=false;$e['reasons'][]='Outside selected cluster';$e['score']=0;}
   $ranked[]=['node_id'=>$n->id,'name'=>$n->name]+$e;
  }
  usort($ranked,fn($a,$b)=>($b['eligible']<=>$a['eligible'])?:($b['score']<=>$a['score'])?:($a['node_id']<=>$b['node_id']));
  $winner=($ranked[0]['eligible']??false)?$ranked[0]:null;$id=null;
  if($v['reserve']&&$winner){$id=DB::table('placement_reservations')->insertGetId(['user_id'=>$u->id,'active_user_id'=>$u->id,'node_id'=>$winner['node_id'],'tier'=>$tier->level,'resources'=>json_encode($need),'score'=>$winner['score'],'created_at'=>now(),'updated_at'=>now()]);}
  DB::table('audit_events')->insert(['actor_id'=>$actor,'action'=>$v['reserve']?'placement.reserve':'placement.preview','details'=>json_encode(['user_id'=>$u->id,'reservation_id'=>$id,'winner'=>$winner['node_id']??null,'resources'=>$need,'load_weight'=>(int)($v['load_weight']??60),'cluster_id'=>$v['cluster_id']??null])]);
  return ['resources'=>$need,'candidates'=>$ranked,'reservation_id'=>$id];
 },5);}
}
