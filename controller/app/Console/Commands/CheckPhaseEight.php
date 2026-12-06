<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseEight extends Command {
 protected $signature='panel:check-phase8';protected $description='Verify website schema';
 public function handle():int {if($this->call('panel:check-phase7')!==0)return self::FAILURE;if(!Schema::hasColumns('hosting_websites',['user_id','node_id','domain','php_version','verification_token','verified_at','ssl_request'])){$this->error('Website schema missing');return self::FAILURE;}$this->info('Website schema present');return self::SUCCESS;}
}
