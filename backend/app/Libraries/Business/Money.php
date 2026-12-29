<?php
namespace App\Libraries\Business;
final class Money
{
    public static function parse($value): int
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $value, $m)) throw new \RuntimeException('Enter a non-negative INR amount with at most two decimal places.', 422);
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }
    public static function format(int $value): string {return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);}
}
