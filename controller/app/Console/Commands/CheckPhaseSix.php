<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseSix extends Command {
 protected $signature='panel:check-phase6';protected $description='Check placement and prior schema';
 public function handle():int {
 if($this->call('panel:check-phase5')!==0)return self::FAILURE;
 if(!Schema::hasTable('placement_reservations')||!Schema::hasColumns('placement_reservations',['id','user_id','active_user_id','node_id','tier','resources','score','released_at','created_at','updated_at'])){$this->error('Placement schema missing');return self::FAILURE;}
 $this->info('Placement schema present');return self::SUCCESS;
 }
}
