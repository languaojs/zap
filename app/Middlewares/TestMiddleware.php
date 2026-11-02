<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\App\Middlewares;

use Zap\Core\Http\Middleware;
use Zap\Core\Http\Request;
use Zap\Core\Http\Response;

final class TestMiddleware implements Middleware
{
    public function process(Request $request, callable $next, mixed ...$params): Response
    {
        // if (isset($_SESSION['user'])) {
        //     return Response::text('Forbidden', 403);
        // }
        return $next($request, ...$params);
    }
}
