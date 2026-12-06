<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseSeven extends Command {
 protected $signature='panel:check-phase7';protected $description='Verify provisioning schema';
 public function handle():int {if($this->call('panel:check-phase6')!==0)return self::FAILURE;if(!Schema::hasTable('account_provisioning')||!Schema::hasColumns('account_provisioning',['user_id','reservation_id','node_id','state','confirmed_at'])){$this->error('Provisioning schema missing');return self::FAILURE;}$this->info('Provisioning schema present');return self::SUCCESS;}
}
