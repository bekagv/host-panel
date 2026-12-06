<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
class CreateAdmin extends Command {
 protected $signature='panel:create-user {email} ';
 protected $description='Create a local panel user interactively';
 public function handle(): int {
 $email=strtolower($this->argument('email'));$role='admin';$first_name=$this->ask('First name');$last_name=$this->ask('Last name');$name=trim($first_name.' '.$last_name);$password=$this->secret('Password (at least 14 characters)');
 $v=Validator::make(compact('email','role','name','first_name','last_name','password'),['email'=>'required|email|max:254|unique:users','role'=>'required|in:admin','first_name'=>'required|string|max:50','last_name'=>'required|string|max:50','name'=>'required|string|max:100','password'=>'required|string|min:14|max:128']);
 if($v->fails()){foreach($v->errors()->all() as $e)$this->error($e);return 1;}
 if($password!==$this->secret('Confirm password')){$this->error('Passwords differ');return 1;}
 $u=User::create(compact('email','role','name','first_name','last_name','password'));$u->markEmailAsVerified();\Illuminate\Support\Facades\DB::table('audit_events')->insert(['actor_id'=>null,'action'=>'user.created','details'=>json_encode(['user_id'=>$u->id,'role'=>$role])]);$this->info('User created. Sign in to enroll two-factor authentication.');return 0;
 }
}
