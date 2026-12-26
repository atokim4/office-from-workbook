<?php

namespace Tests\Import;

use App\Import\Names;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NamesTest extends TestCase
{
    public static function pairs(): array
    {
        return array_map(fn ($p) => array_combine(['a', 'b', 'expected'], $p), [
            ['Brightwater Dental Ltd', 'BRIGHTWATER DENTAL LIMITED.', 'same'], ['Harbour & Vine', 'Harbour and Vine', 'same'], ["St Mary's School", 'Saint Marys School', 'same'], ['J.B. Hall', 'JB Hall', 'same'],
            ['Brightwater Dental', 'Brightwater Dental Ltd', 'close'], ['Brightwater', 'Brigthwater', 'close'], ['Vantage Lettings', 'Vantage Letings', 'close'], ['Marlow', 'Malrow', 'close'], ['Hill View', 'Hillview', 'close'],
            ['Park Café', 'Park Cafe', 'close'], ['J Smith', 'John Smith', 'close'], ['Mrs Okonjo', 'D Okonjo', 'close'], ['Oak Lodge', 'Oak Lodge Care Home', 'close'], ['Mr & Mrs Jones', 'D Jones', 'close'], ['Amber Clinic', 'Ember Clinic', 'close'],
            ['Larch Library', 'Birch Library', 'different'], ['Marsh Pottery', 'Larch Pottery', 'different'], ['Flat 1 Meadow Court', 'Flat 2 Meadow Court', 'different'], ['A1 Taxis', 'A2 Taxis', 'different'], ['Plot 1024 Fen Road', 'Plot 1025 Fen Road', 'different'],
            ['John Smith', 'Jane Smith', 'different'], ['Lee', 'Leek', 'close'], ['Ann Lee', 'Ann Fox', 'different'], ['Smith & Sons', 'Smith Brothers', 'different'],
        ]);
    }

    #[DataProvider('pairs')]
    public function test_names(string $a, string $b, string $expected): void
    {
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            $this->assertSame($expected, Names::key($x) === Names::key($y) ? 'same' : (Names::close($x, $y) ? 'close' : 'different'), "$x / $y");
        }
    }
}
