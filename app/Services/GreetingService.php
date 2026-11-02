<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\App\Services;

final class GreetingService
{
    public function greet(string $name): string
    {
        return 'Hello, ' . $name . '!';
    }
}
