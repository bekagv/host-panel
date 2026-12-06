<?php
namespace App\Support;
class NodeEligibility {
 public static function evaluate($n,$p,$c,array $m,int $now):array {
 $reasons=[]; $available=[];
 if($n->revoked||$n->maintenance) $reasons[]='Node revoked or in maintenance';
 if(!$n->last_seen||strtotime($n->last_seen)<=$now-60) $reasons[]='Heartbeat stale';
 if(!$p||!$c||!$c->enabled||$p->draining) $reasons[]='Cluster or capacity not enabled';
 if(($m['installation']['state']??null)!=='complete') $reasons[]='Base installation not complete';
 foreach(['lshttpd','mysqld'] as $s) if(($m['installation']['services'][$s]??null)!=='active') $reasons[]="$s not active";
 if(($m['cpu_pct']??null)===null||$m['cpu_pct']>=85) $reasons[]='CPU unavailable or busy';
 foreach(['ram','disk'] as $k) if(empty($m[$k.'_total'])||!isset($m[$k.'_used'])||$m[$k.'_used']<0||$m[$k.'_used']/$m[$k.'_total']>=0.85) $reasons[]="$k unavailable or busy";
 if(!isset($m['disk_available'])) $reasons[]='Disk availability unknown';
 if($p){
 $limits=['accounts'=>$p->max_accounts,'websites'=>$p->max_websites,'cpu'=>min($p->cpu_limit,(int)($m['cores']??0))-$p->reserve_cpu,'ram_mb'=>min($p->ram_limit_mb,(int)floor(($m['ram_total']??0)/1048576))-$p->reserve_ram_mb,'disk_gb'=>min($p->disk_limit_gb,(int)floor(($m['disk_total']??0)/1073741824))-$p->reserve_disk_gb];
 foreach($limits as $k=>$limit){$available[$k]=max(0,$limit-$p->{'allocated_'.$k});if($k==='disk_gb'&&isset($m['disk_available']))$available[$k]=min($available[$k],max(0,(int)floor($m['disk_available']/1073741824)-($p->held_disk_gb??0)));if($available[$k]<=0)$reasons[]="$k capacity exhausted";}
 }
 return ['eligible'=>!$reasons,'reasons'=>$reasons,'available'=>$available];
 }
}
