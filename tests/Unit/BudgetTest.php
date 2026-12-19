<?php

namespace Tests\Unit;

use App\RoadAI\Services\Budget;
use PHPUnit\Framework\TestCase;

final class BudgetTest extends TestCase
{
    public function test_shares_preserve_every_kopeck(): void
    {
        $estimate = ['consumption' => 8, 'factor' => 1, 'price' => 6000,
            'nights' => 0, 'rooms' => 1, 'night' => 0, 'days' => 1,
            'food' => 0, 'toll' => 0, 'extra' => 1];
        $result = Budget::calculate($estimate, 100000, 3);

        $this->assertSame(48001, $result['total']);
        $this->assertSame([16001, 16000, 16000], $result['shares']);
        $this->assertSame($result['total'], array_sum($result['shares']));
    }
}
