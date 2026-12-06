<?php
require __DIR__.'/../app/Support/Entitlement.php';
use App\Support\Entitlement;
$base=[0,5,15,30,60,100];
foreach([0=>0,1=>5,2=>15,3=>30,4=>60,5=>100,6=>150,7=>200,10=>350] as $count=>$expected){
 $e=Entitlement::fromCount($count,$base[min(5,$count)]);
 if($e['disk_gb']!==$expected || $e['tier']!==min(5,$count)) throw new RuntimeException('Failed count '.$count);
}
if(Entitlement::fromCount(6,120)['disk_gb']!==170) throw new RuntimeException('Custom base failed');
echo "10 entitlement cases passed\n";
