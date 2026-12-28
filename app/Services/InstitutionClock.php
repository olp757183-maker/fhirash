<?php
namespace App\Services;
use App\Models\Setting;
use Carbon\CarbonImmutable;
class InstitutionClock {
 public static function timezone(): string { return Setting::get('timezone','Asia/Aden') ?: 'Asia/Aden'; }
 public static function now(): CarbonImmutable { return CarbonImmutable::now(static::timezone()); }
 public static function today(): CarbonImmutable { return static::now()->startOfDay(); }
 /** Whole days from $date (institution tz) to today; positive = past. */
 public static function daysPast($date): int {
  if(!$date) return 0;
  $d=CarbonImmutable::parse($date)->setTimezone(static::timezone())->startOfDay();
  return (int)$d->diffInDays(static::today(), false);
 }
}
