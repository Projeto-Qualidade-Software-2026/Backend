<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Health\HealthCheck;

header('Content-Type: application/json');

echo json_encode((new HealthCheck())->status());
