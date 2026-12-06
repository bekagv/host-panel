<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseEightTwo extends Command {
 protected $signature='panel:check-phase82';
 protected $description='Verify website deployment job schema';
 public function handle():int {return $this->call('panel:check-phase81')===0 && Schema::hasColumns('website_deployment_jobs',['website_id','node_id','state','manifest']) ? self::SUCCESS : self::FAILURE;}
}
