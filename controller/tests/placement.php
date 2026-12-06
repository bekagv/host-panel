<?php
require __DIR__.'/cluster.php';
require __DIR__.'/../app/Support/Placement.php';
use App\Support\Placement;
$need=['accounts'=>1,'websites'=>3,'cpu'=>2,'ram_mb'=>2048,'disk_gb'=>15];
$a=Placement::rank($n,$p,$c,$m,$need,$now);check($a['eligible'],'fit');
$busy=$m;$busy['cpu_pct']=70;$b=Placement::rank($n,$p,$c,$busy,$need,$now);check($a['score']>$b['score'],'load weighting');
$huge=$need;$huge['disk_gb']=100;check(!Placement::rank($n,$p,$c,$m,$huge,$now)['eligible'],'tier too large');
$held=Placement::effective($p,[$need,$need]);check($held->allocated_cpu===6 && $p->allocated_cpu===2,'separate holds');check(!Placement::rank($n,$held,$c,$m,$need,$now)['eligible'],'no CPU overbooking');
$low=$m;$low['disk_available']=40*1073741824;check(!Placement::rank($n,$held,$c,$low,$need,$now)['eligible'],'physical disk holds');
unset($low['disk_available']);check(!Placement::rank($n,$p,$c,$low,$need,$now)['eligible'],'missing physical disk');
check(!Placement::rank($n,null,null,$m,$need,$now)['eligible'],'unassigned');
echo "8 placement checks passed\n";
