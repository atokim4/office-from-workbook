<?php

namespace App\Demo;

use App\Office\Refused;

/** What the public demo doesn't let anyone do. */
final class Demo
{
    public static function closed(string $why): void
    {
        if (config('demo.on')) {
            throw new Refused($why, 403);
        }
    }
}
