<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail {
 use \Illuminate\Notifications\Notifiable;
 protected $fillable=['name','first_name','last_name','email','password','role','totp_secret','totp_last'];
 protected $hidden=['password','remember_token','totp_secret','totp_last'];
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','totp_secret'=>'encrypted','totp_last'=>'integer']; }
}
