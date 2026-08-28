<?php

declare(strict_types=1);

namespace App\Health;

class HealthCheck
{
    public function status(): array
    {
        return [
            'status' => 'ok',
        ];
    }
}
