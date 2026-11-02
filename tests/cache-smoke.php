<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Container\Container;
use Zap\Core\Http\Request;
use Zap\Core\Http\Response;
use Zap\Core\Http\Router;
use Zap\Core\Utils\CacheManager;

require dirname(__DIR__) . '/bootstrap/boot.php';

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_SCHEME'] = 'http';

final class CacheSmokeController
{
    public function show(int $id): Response
    {
        return Response::json(['id' => $id]);
    }
}

function cacheCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$cacheDirectory = BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache'
    . DIRECTORY_SEPARATOR . '.smoke-' . bin2hex(random_bytes(6));
$cache = new CacheManager($cacheDirectory);

try {
    $sourceRouter = new Router(new Container());
    $sourceRouter->get('/cached/{id}', [CacheSmokeController::class, 'show'])
        ->where('id', '[0-9]+')
        ->name('cached.show')
        ->middleware('cache-test', ['reader']);
    $definitions = $sourceRouter->routeCacheData();

    $cachedRouter = new Router(new Container());
    $middlewareRan = false;
    $cachedRouter->aliasMiddleware(
        'cache-test',
        static function (Request $request, callable $next, string $role) use (&$middlewareRan): Response {
            $middlewareRan = $role === 'reader';
            return $next($request);
        }
    );
    $cachedRouter->loadRoutesCache($definitions);
    $response = $cachedRouter->dispatch(new Request([], [], [
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => '/cached/7',
    ]));
    cacheCheck(
        json_decode($response->content(), true) === ['id' => 7],
        'Cached routes should preserve controller actions and dynamic parameters.'
    );
    cacheCheck($middlewareRan, 'Cached routes should preserve middleware aliases and parameters.');
    cacheCheck(
        $cachedRouter->url('cached.show', ['id' => 7]) === '/cached/7',
        'Cached routes should preserve named route URLs.'
    );
    cacheCheck(
        $cachedRouter->dispatch(new Request([], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/cached/nope',
        ]))->status() === 404,
        'Cached route constraints should reject invalid parameters.'
    );

    $uncacheableRouter = new Router();
    $uncacheableRouter->get('/closure', static fn (): Response => Response::text('closure'));
    try {
        $uncacheableRouter->routeCacheData();
        throw new RuntimeException('Route caching should reject closure actions.');
    } catch (RuntimeException $exception) {
        cacheCheck(
            str_contains($exception->getMessage(), 'Cannot cache route'),
            'Uncacheable routes should return an actionable error.'
        );
    }

    $controllerMap = Router::buildControllerMap();
    cacheCheck(isset($controllerMap['homecontroller']), 'Controller map generation should discover application controllers.');
    $uncachedControllerRouter = new Router(new Container());
    $uncachedControllerRouter->get('/uncached-controller', 'HomeController@index');
    $uncachedControllerResponse = $uncachedControllerRouter->dispatch(new Request([], [], [
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => '/uncached-controller',
    ]));
    cacheCheck(
        str_contains($uncachedControllerResponse->content(), '<h1>Welcome to Zap PHP Framework</h1>'),
        'Controller resolution should retain its uncached lookup behavior.'
    );
    if (!$cache->put('controllers.php', "<?php\nreturn " . var_export($controllerMap, true) . ";\n")) {
        throw new RuntimeException('Unable to write the controller cache smoke-test fixture.');
    }

    $controllerRouter = new Router(new Container());
    $controllerRouter->setCacheManager($cache);
    $controllerRouter->enableControllerCache();
    $controllerRouter->get('/cached-controller', 'HomeController@index');
    $controllerResponse = $controllerRouter->dispatch(new Request([], [], [
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => '/cached-controller',
    ]));
    cacheCheck(
        str_contains($controllerResponse->content(), '<h1>Welcome to Zap PHP Framework</h1>'),
        'Controller cache should resolve short controller names from its generated map.'
    );
} finally {
    $cache->forget('routes.php');
    $cache->forget('controllers.php');
    if (is_dir($cacheDirectory)) {
        rmdir($cacheDirectory);
    }
}

echo "Cache smoke checks passed.\n";
