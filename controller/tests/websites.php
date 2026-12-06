<?php
require __DIR__.'/../app/Support/Website.php';
use App\Support\Website;
$cases=['EXAMPLE.COM'=>'example.com','a.example.com'=>'a.example.com','https://example.com'=>null,'a..com'=>null,'a;touch.com'=>null,'127.0.0.1'=>null,'a.local'=>null,'-a.com'=>null,'*.example.com'=>null];
foreach($cases as $input=>$expected){if(Website::domain($input)!==$expected)throw new RuntimeException('Domain test failed: '.$input);}
if(Website::root(1,2,'example.com')!=='/home/hpc1/domains/example.com/public_html'||Website::root(1,1,'example.com',true)!=='/home/hpc1/public_html')throw new RuntimeException('Root test failed');
echo "10 website helper tests passed\n";
