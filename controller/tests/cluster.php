<?php
require __DIR__.'/../app/Support/NodeEligibility.php';
use App\Support\NodeEligibility;
$now=time();$n=(object)['revoked'=>false,'maintenance'=>false,'last_seen'=>date('c',$now)];$c=(object)['enabled'=>true];$p=(object)['draining'=>false,'max_accounts'=>20,'max_websites'=>50,'cpu_limit'=>8,'ram_limit_mb'=>8192,'disk_limit_gb'=>100,'reserve_cpu'=>1,'reserve_ram_mb'=>1024,'reserve_disk_gb'=>10,'allocated_accounts'=>2,'allocated_websites'=>3,'allocated_cpu'=>2,'allocated_ram_mb'=>2048,'allocated_disk_gb'=>20];$m=['installation'=>['state'=>'complete','services'=>['lshttpd'=>'active','mysqld'=>'active']],'cpu_pct'=>20,'cores'=>8,'ram_total'=>8589934592,'ram_used'=>2147483648,'disk_total'=>107374182400,'disk_used'=>21474836480,'disk_available'=>85899345920];
function check($v,$msg){if(!$v)throw new RuntimeException($msg);}
$r=NodeEligibility::evaluate($n,$p,$c,$m,$now);check($r['eligible'],'healthy node');check($r['available']['cpu']===5,'CPU reservation');check($r['available']['disk_gb']===70,'disk reservation');
foreach(['maintenance','revoked'] as $k){$x=clone $n;$x->$k=true;check(!NodeEligibility::evaluate($x,$p,$c,$m,$now)['eligible'],$k);}
$x=clone $n;$x->last_seen=date('c',$now-61);check(!NodeEligibility::evaluate($x,$p,$c,$m,$now)['eligible'],'stale');
$x=clone $p;$x->draining=true;check(!NodeEligibility::evaluate($n,$x,$c,$m,$now)['eligible'],'draining');
check(!NodeEligibility::evaluate($n,null,null,$m,$now)['eligible'],'unassigned');
$x=clone $p;$x->allocated_accounts=20;check(!NodeEligibility::evaluate($n,$x,$c,$m,$now)['eligible'],'full');
$x=$m;$x['installation']['services']['mysqld']='failed';check(!NodeEligibility::evaluate($n,$p,$c,$x,$now)['eligible'],'failed service');
$x=$m;$x['cpu_pct']=85;check(!NodeEligibility::evaluate($n,$p,$c,$x,$now)['eligible'],'busy');
$x=$m;$x['disk_available']=0;check(!NodeEligibility::evaluate($n,$p,$c,$x,$now)['eligible'],'disk full');
echo "12 cluster checks passed\n";
