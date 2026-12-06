<?php
namespace App\Support;
final class Website {
 public static function domain(string $raw):?string {
  $d=strtolower(trim($raw));
  if(strlen($d)>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$d))return null;
  if(filter_var($d,FILTER_VALIDATE_IP)||preg_match('/\.(localhost|local|internal|invalid|test|example)$/D',$d))return null;
  return $d;
 }
 public static function root(int $user,int $site,?string $domain=null,bool $primary=false):string {
  if($primary)return "/home/hpc$user/public_html";
  if($domain===null||self::domain($domain)!==$domain)throw new \InvalidArgumentException("Valid domain required");
  return "/home/hpc$user/domains/$domain/public_html";
 }
}
