<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseEightOne extends Command {
 protected $signature='panel:check-phase81';protected $description='Verify website runtime schema';
 public function handle():int {if($this->call('panel:check-phase8')!==0)return self::FAILURE;return Schema::hasColumns('hosting_websites',['runtime_status','applied_php_version','activated_at','ssl_expires_at'])?self::SUCCESS:self::FAILURE;}
}
