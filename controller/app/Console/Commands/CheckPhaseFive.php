<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
class CheckPhaseFive extends Command {
 protected $signature='panel:check-phase5';
 protected $description='Check required controller tables and columns without modifying data';
 public function handle():int {
  $required=[
   'users'=>['id','role','totp_secret','totp_last','email_verified_at'],
   'support_categories'=>['id','name','issues','enabled'],
   'support_tickets'=>['id','user_id','category','issue','subject','resource','restore_point','impact','description','status'],
   'support_replies'=>['id','ticket_id','user_id','body','internal'],
   'addon_products'=>['kind','units','monthly_cents','yearly_cents','max_quantity','enabled'],
   'stripe_settings'=>['mode','publishable','secret','webhook'],
   'ip_inventory'=>['id','address','node_label','provider','interface','prefix','method','status'],
   'hosting_nodes'=>['id','name','region','maintenance','revoked','last_seen','metrics','agent_hash'],
   'hosting_clusters'=>['id','name','region','enabled'],
   'node_capacity_profiles'=>['node_id','cluster_id','draining','max_accounts','max_websites','cpu_limit','ram_limit_mb','disk_limit_gb','reserve_cpu','reserve_ram_mb','reserve_disk_gb','allocated_accounts','allocated_websites','allocated_cpu','allocated_ram_mb','allocated_disk_gb'],
  ];$ok=true;
  foreach($required as $table=>$cols){if(!Schema::hasTable($table)||!Schema::hasColumns($table,$cols)){$this->error($table.': missing table or columns');$ok=false;}else $this->info($table.': present');}
  return $ok?self::SUCCESS:self::FAILURE;
 }
}
