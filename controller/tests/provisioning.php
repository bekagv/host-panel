<?php
require __DIR__.'/../app/Support/Placement.php';
require __DIR__.'/../app/Support/Provisioning.php';
use App\Support\Provisioning;
$a=['accounts'=>1,'websites'=>3,'cpu'=>2,'ram_mb'=>2048,'disk_gb'=>15];
foreach([[true,$a,$a],[false,null,$a],[false,$a,array_replace($a,['disk_gb'=>5])],[false,$a,[]]] as [$expected,$need,$held]){if(Provisioning::matches($need,$held)!==$expected)throw new RuntimeException('Mismatch test failed');}echo "4 provisioning entitlement checks passed\n";
