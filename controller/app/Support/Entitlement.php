<?php
namespace App\Support;
final class Entitlement {
 public const MAX_TIER = 5;
 public const EXTRA_GB = 50;
 public static function fromCount(int $count, int $baseGb): array {
  if ($count < 0 || $baseGb < 0) throw new \InvalidArgumentException('Invalid entitlement');
  $extra = max(0, $count - self::MAX_TIER) * self::EXTRA_GB;
  return ['code_count'=>$count,'tier'=>min($count,self::MAX_TIER),'extra_disk_gb'=>$extra,'disk_gb'=>$count ? $baseGb+$extra : 0];
 }
}
