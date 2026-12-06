<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
class ResetTwoFactor extends Command {
 protected $signature='panel:reset-2fa {email}';
 protected $description='Password-verified local authenticator recovery';
 public function handle():int {
  if(!app()->isDownForMaintenance() || config('session.driver')!=='database'){$this->error('Maintenance mode and database sessions required.');return self::FAILURE;}
  $u=User::where('email',strtolower(trim($this->argument('email'))))->first();
  $password=$this->secret('Existing account password');
  if(!$u||!$u->hasVerifiedEmail()||!is_string($password)||!Hash::check($password,$u->password)){$this->error('Account recovery verification failed.');return self::FAILURE;}
  if(!$this->confirm('Reset authenticator for '.$u->email.' and revoke sessions?'))return self::FAILURE;
  DB::transaction(function()use($u,$password){
   $a=User::lockForUpdate()->findOrFail($u->id);
   if(!Hash::check($password,$a->password)||!$a->hasVerifiedEmail())throw new \RuntimeException('Account changed; retry recovery');
   $a->forceFill(['password'=>Hash::make($password),'totp_secret'=>null,'totp_last'=>null,'remember_token'=>null])->save();
   DB::table(config('session.table','sessions'))->where('user_id',$a->id)->delete();
   DB::table('audit_events')->insert(['actor_id'=>null,'action'=>'2fa.recovery','details'=>json_encode(['user_id'=>$a->id,'method'=>'local_password_verified'])]);
  });
  $this->info('Recovery complete. Fresh enrollment required at next sign-in.');return self::SUCCESS;
 }
}
