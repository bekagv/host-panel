<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
class PanelController {
 private function event(string $action, ?int $actor=null): void {DB::table('audit_events')->insert(['action'=>$action,'actor_id'=>$actor]);}
 public function session(Request $r){return response()->json(['user'=>$r->user(),'csrf'=>csrf_token()])->header('Cache-Control','no-store');}
 public function login(Request $r){
 $r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:128']);
 abort_if(Auth::check(),409);$r->session()->forget(['pending_user','pending_secret','pending_until','pending_password']);
 $u=User::where('email',strtolower($r->email))->first();
 if(!$u || !Hash::check($r->password,$u->password)){$this->event('login.failed');return response()->json(['message'=>'Invalid credentials.'],422);}
 abort_unless($u->hasVerifiedEmail(),403,'Verify your email first.');$r->session()->regenerate();$secret=$u->totp_secret?: (new Google2FA)->generateSecretKey(32);
 $r->session()->put(['pending_user'=>$u->id,'pending_secret'=>$secret,'pending_until'=>time()+300,'pending_password'=>hash('sha256',$u->password)]);
 return response()->json(['enroll'=>!$u->totp_secret,'secret'=>$u->totp_secret?null:$secret,'csrf'=>csrf_token()])->header('Cache-Control','no-store');
 }
 public function verify(Request $r){
 $r->validate(['code'=>'required|digits:6']);abort_if(Auth::check(),409);
 if(!$r->session()->get('pending_user') || time()>$r->session()->get('pending_until',0))abort(422,'Sign in again.');
 $id=$r->session()->get('pending_user');$secret=$r->session()->get('pending_secret');
 $u=DB::transaction(function()use($id,$secret,$r){
 $u=User::lockForUpdate()->findOrFail($id);
 abort_unless($u->hasVerifiedEmail(),403,"Verify your email first.");
 abort_unless(hash_equals(hash('sha256',$u->password),(string)$r->session()->get('pending_password')),422,'Sign in again.');
 if($u->totp_secret && !hash_equals($u->totp_secret,$secret))abort(422,'Sign in again.');
 $step=(new Google2FA)->verifyKeyNewer($secret,(string)$r->code,$u->totp_last??0,1);
 if($step===false)abort(422,'Invalid or previously used code.');
 $u->totp_secret=$secret;$u->totp_last=$step;$u->save();return $u;
 });
 $r->session()->forget(['pending_user','pending_secret','pending_until','pending_password']);Auth::login($u);$r->session()->regenerate();$this->event('login.success',$u->id);
 return response()->json(['user'=>$u,'csrf'=>csrf_token()]);
 }
 public function logout(Request $r){if(Auth::check())$this->event('logout',Auth::id());Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return response()->json(['csrf'=>csrf_token()]);}
 public function dashboard(Request $r){return response()->json(['version'=>'0.9.2-dev','role'=>$r->user()->role,'nodes'=>null,'accounts'=>null,'websites'=>null,'phase'=>8]);}
 public function audit(Request $r){abort_unless($r->user()->role==='admin',403);return response()->json(DB::table('audit_events')->orderByDesc('id')->paginate(25));}
}
