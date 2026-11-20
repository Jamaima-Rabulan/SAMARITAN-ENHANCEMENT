<?php

return [
    // Sanctum matches the submitted stack; JWT remains available for SIRPJ exercises.
    'driver' => env('AUTH_TOKEN_DRIVER', 'sanctum'),
    'ttl' => (int) env('JWT_TTL', 480),
];
