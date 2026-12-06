<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class Provisioning {
 public static function requirements(int $id):?array {
  $count=DB::table('activation_codes')->where('user_id',$id)->where('status','redeemed')->count();
  if(!$count)return null;
  $tier=DB::table('hosting_tiers')->where('level',min(5,$count))->first();if(!$tier)return null;
  return ['accounts'=>1,'websites'=>(int)$tier->websites,'cpu'=>(int)$tier->cpu,'ram_mb'=>(int)$tier->ram_mb,'disk_gb'=>(int)$tier->disk_gb+max(0,$count-5)*50];
 }
 public static function matches(?array $need,array $held):bool {if(!$need)return false;foreach(Placement::KEYS as $k)if(!isset($held[$k])||$need[$k]!==$held[$k])return false;return true;}
 public static function plan(int $id):string {
  return DB::transaction(function()use($id){
   $u=User::lockForUpdate()->findOrFail($id);if($u->role!=='customer'||!$u->hasVerifiedEmail())return 'Not eligible';
   if(DB::table('account_provisioning')->where('user_id',$id)->exists())return 'Already planned';
   $need=self::requirements($id);if(!$need)return 'No entitlement';
   $hold=DB::table('placement_reservations')->where('active_user_id',$id)->first();
   if(!$hold){$result=(new PlacementService)->choose(['email'=>$u->email,'reserve'=>true],null);if(!$result['reservation_id'])return 'No eligible node';$hold=DB::table('placement_reservations')->find($result['reservation_id']);}
   // Lock node before reservation, matching release order.
   $node=DB::table('hosting_nodes')->lockForUpdate()->find($hold->node_id);
   $hold=DB::table('placement_reservations')->lockForUpdate()->find($hold->id);
   if($hold->released_at||!self::matches($need,json_decode($hold->resources,true)))return 'Reservation needs review';
   $p=DB::table('node_capacity_profiles')->where('node_id',$node->id)->first();$c=$p?DB::table('hosting_clusters')->find($p->cluster_id):null;
   if(!$p||!$c||!$c->enabled||$p->draining||$node->revoked||$node->maintenance||!$node->last_seen||strtotime($node->last_seen)<=time()-60)return 'Node needs review';
   $metrics=json_decode($node->metrics??'null',true)?:[];
   $other=DB::table('placement_reservations')->where('node_id',$node->id)->whereNull('released_at')->where('id','!=',$hold->id)->get();
   $effective=Placement::effective($p,$other->map(fn($h)=>json_decode($h->resources,true,512,JSON_THROW_ON_ERROR)));
   if(!Placement::rank($node,$effective,$c,$metrics,$need,time())['eligible'])return 'Node capacity or health needs review';
   DB::table('account_provisioning')->insert(['user_id'=>$id,'reservation_id'=>$hold->id,'node_id'=>$node->id,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('audit_events')->insert(['action'=>'provisioning.planned','details'=>json_encode(['user_id'=>$id,'reservation_id'=>$hold->id])]);return 'Planned';
  },5);
 }
}
