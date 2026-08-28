<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use App\Health\HealthCheck;
use PHPUnit\Framework\TestCase;

class HealthCheckTest extends TestCase
{
    public function testStatusReturnsOk(): void
    {
        $healthCheck = new HealthCheck();

        $this->assertSame(['status' => 'ok'], $healthCheck->status());
    }
}
