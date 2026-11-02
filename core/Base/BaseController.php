<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Base;

use Zap\Core\Http\Request;
use Zap\Core\Http\Response;
use Zap\Core\Utils\AssetsLoader;

abstract class BaseController
{
    public function __construct(
        protected Request $request,
        protected AssetsLoader $assetLoader
    ) {
    }

    protected function view(string $name, array $data = [], array $assets = [], array $partials = []): Response
    {
        if (isset($assets['css'])) {
            $this->assetLoader->css($assets['css'], $assets['cssSource'] ?? 'auto');
        }
        if (isset($assets['js'])) {
            $this->assetLoader->js($assets['js'], $assets['jsSource'] ?? 'auto');
        }
        if (!empty($partials)) {
            $data['partials'] = $partials;
        }

        return BaseView::render($name, $data, $this->assetLoader->all(), $this->assetLoader, $partials);
    }

    protected function assets(): AssetsLoader
    {
        return $this->assetLoader;
    }

    protected function model(string $name): mixed
    {
        return \model($name);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function xml(string|\SimpleXMLElement|array $data, int $status = 200, string $root = 'root'): Response
    {
        return Response::xml($data, $status, [], $root);
    }

    protected function sitemap(array $urls, int $status = 200): Response
    {
        return Response::sitemap($urls, $status);
    }

    protected function html(string $content, int $status = 200): Response
    {
        return Response::html($content, $status);
    }

    protected function text(string $content, int $status = 200): Response
    {
        return Response::text($content, $status);
    }

    protected function redirect(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }
}