<?php
namespace App\Support;
final class Placement {
 public const KEYS=['accounts','websites','cpu','ram_mb','disk_gb'];
 public static function effective($profile, iterable $holds):object {
  $p=clone $profile;$p->held_disk_gb=0;
  foreach($holds as $hold){foreach(self::KEYS as $k)$p->{'allocated_'.$k}+=(int)$hold[$k];$p->held_disk_gb+=(int)$hold['disk_gb'];}
  return $p;
 }
 public static function rank($node,$profile,$cluster,array $metrics,array $need,int $now,int $loadWeight=60):array {
  $e=NodeEligibility::evaluate($node,$profile,$cluster,$metrics,$now);
  foreach(self::KEYS as $k)if(($e['available'][$k]??0)<$need[$k])$e['reasons'][]='Insufficient '.$k;
  $e['eligible']=!$e['reasons'];$e['score']=0;
  if($e['eligible']){
   $headroom=0;foreach(self::KEYS as $k)$headroom+=1-$need[$k]/$e['available'][$k];
   $load=($metrics['cpu_pct']/100+$metrics['ram_used']/$metrics['ram_total']+$metrics['disk_used']/$metrics['disk_total'])/3;
   $weight=max(0,min(100,$loadWeight))/100;
   $e['score']=(int)round(1000*($weight*(1-$load)+(1-$weight)*$headroom/5));
  }
  return $e;
 }
}
