<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\Placement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PlacementController {
 private function admin(Request $r):void {abort_unless($r->user()?->role==='admin',403);}
 private function audit(Request $r,string $action,array $data):void {DB::table('audit_events')->insert(['actor_id'=>$r->user()->id,'action'=>$action,'details'=>json_encode($data)]);}
 public function index(Request $r){$this->admin($r);return ['clusters'=>DB::table('hosting_clusters')->orderBy('name')->get(['id','name','enabled']), 'reservations'=>DB::table('placement_reservations as p')->join('users as u','u.id','=','p.user_id')->join('hosting_nodes as n','n.id','=','p.node_id')->select('p.*','u.email','n.name as node_name')->orderByDesc('p.id')->paginate(50)];}
 public function choose(Request $r){$this->admin($r);$v=$r->validate(['email'=>'required|email|max:254','cluster_id'=>'nullable|integer|exists:hosting_clusters,id','reserve'=>'required|boolean','load_weight'=>'sometimes|integer|min:0|max:100']);return (new \App\Support\PlacementService)->choose($v,$r->user()->id);}
 public function release(Request $r,int $id){$this->admin($r);return DB::transaction(function()use($r,$id){$h=DB::table('placement_reservations')->find($id);abort_unless($h,404);DB::table('hosting_nodes')->lockForUpdate()->find($h->node_id);$h=DB::table('placement_reservations')->lockForUpdate()->find($id);abort_if($h->released_at,409,'Already released');abort_if(DB::table('account_provisioning')->where('reservation_id',$id)->exists(),409,'Provisioning owns this reservation; retain until reviewed decommissioning.');DB::table('placement_reservations')->where('id',$id)->update(['active_user_id'=>null,'released_at'=>now(),'updated_at'=>now()]);$this->audit($r,'placement.released',['reservation_id'=>$id]);return ['ok'=>true];},5);}
}
