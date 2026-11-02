<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

interface Middleware
{
    public function process(Request $request, callable $next, mixed ...$params): Response;
}
