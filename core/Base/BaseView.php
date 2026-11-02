<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Base;

use eftec\bladeone\BladeOne;
use Zap\Core\Container\Container;
use Zap\Core\Http\Request;
use Zap\Core\Http\Response;
use Zap\Core\Utils\AssetsLoader;

final class BaseView
{
    private static ?BladeOne $blade = null;

    public static function render(
        string $name,
        array $data = [],
        array $assets = [],
        ?AssetsLoader $assetLoader = null,
        array $partials = []
    ): Response
    {
        $name = str_replace(['/', '\\'], '.', trim($name));
        if ($name === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $name) !== 1 || str_contains($name, '..')) {
            throw new \InvalidArgumentException('Invalid view name.');
        }

        $templatePath = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR
            . str_replace('.', DIRECTORY_SEPARATOR, $name) . '.blade.php';
        if (!is_file($templatePath)) {
            throw new \RuntimeException("View template not found: {$name}");
        }
        if ($assetLoader === null) {
            $container = $GLOBALS['zap_container'] ?? null;
            $request = $container instanceof Container && $container->has(Request::class)
                ? $container->get(Request::class)
                : null;
            $assetLoader = new AssetsLoader($request);
            if (isset($assets['css'])) {
                $assetLoader->css($assets['css'], $assets['cssSource'] ?? 'auto');
            }
            if (isset($assets['js'])) {
                $assetLoader->js($assets['js'], $assets['jsSource'] ?? 'auto');
            }
        }

        $assets = $assetLoader->all();
        $data['assets'] = $assets;
        $data['cssAssets'] = $assets['css'] ?? [];
        $data['jsAssets'] = $assets['js'] ?? [];
        $data['partials'] = $partials;
        $html = self::engine()->run($name, $data);
        return Response::html($html);
    }

    private static function engine(): BladeOne
    {
        if (self::$blade === null) {
            $views = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views';
            $cache = BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'views';
            if (!is_dir($cache) && !mkdir($cache, 0775, true) && !is_dir($cache)) {
                throw new \RuntimeException("Unable to create Blade cache directory: {$cache}");
            }
            self::$blade = new BladeOne($views, $cache, BladeOne::MODE_AUTO);
        }
        return self::$blade;
    }
}