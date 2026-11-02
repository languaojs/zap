<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

use Zap\Core\Http\Request;

final class AssetsLoader
{
    private array $css = [];
    private array $js = [];

    public function __construct(private ?Request $request = null)
    {
        $this->css = $this->defaultAssets('css');
        $this->js = $this->defaultAssets('js');
    }

    public function css(string|array $assets, string $source = 'auto'): self
    {
        $this->css = $this->addAssets($this->css, $assets, 'css', $source);
        return $this;
    }

    public function js(string|array $assets, string $source = 'auto'): self
    {
        $this->js = $this->addAssets($this->js, $assets, 'js', $source);
        return $this;
    }

    public function all(): array
    {
        return ['css' => array_values($this->css), 'js' => array_values($this->js)];
    }

    public function url(string $asset): string
    {
        return $this->localUrl($asset);
    }

    private function addAssets(array $registered, string|array $assets, string $type, string $source): array
    {
        if (!in_array($source, ['auto', 'local', 'cdn'], true)) {
            throw new \InvalidArgumentException("Unknown {$type} asset source: {$source}");
        }

        $catalog = $this->catalog($type);
        foreach ((array) $assets as $nickname) {
            if (!is_string($nickname) || !isset($catalog[$nickname])) {
                throw new \InvalidArgumentException("Unknown {$type} asset nickname: " . (string) $nickname);
            }

            $definition = $catalog[$nickname];
            $hasCdn = is_string($definition['cdn']) && $definition['cdn'] !== '';
            $useCdn = $source === 'cdn' || ($source === 'auto' && $hasCdn);

            if ($useCdn) {
                if (!$hasCdn) {
                    throw new \RuntimeException("The {$type} asset {$nickname} has no CDN URL configured.");
                }
                $url = $definition['cdn'];
            } else {
                $url = $this->localUrl($definition['file']);
            }

            $entry = [
                'nickname' => $nickname,
                'url' => $url,
                'attributes' => $definition['attributes'] ?? [],
            ];
            if ($type === 'js') {
                $entry['type'] = $definition['type'];
            }
            $registered[$nickname] = $entry;
        }

        return $registered;
    }

    private function defaultAssets(string $type): array
    {
        $catalog = $this->catalog($type);
        $defaults = [];
        foreach ($catalog as $nickname => $definition) {
            if (($definition['default'] ?? false) !== true) {
                continue;
            }

            $source = ($definition['cdn'] ?? null) !== null ? 'cdn' : 'local';
            $defaults = $this->addAssets($defaults, $nickname, $type, $source);
        }
        return $defaults;
    }

    private function catalog(string $type): array
    {
        $path = BASE_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . $type . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException("Missing {$type} asset catalog: {$path}");
        }

        $items = require $path;
        if (!is_array($items)) {
            throw new \RuntimeException("The {$type} asset catalog must return an array.");
        }

        $catalog = [];
        foreach ($items as $item) {
            if (!is_array($item)
                || !isset($item['nickname'], $item['file'])
                || !is_string($item['nickname'])
                || !is_string($item['file'])
                || $item['nickname'] === ''
                || trim($item['file']) === ''
                || array_key_exists($item['nickname'], $catalog)
            ) {
                throw new \RuntimeException("Each {$type} asset requires a unique nickname and local file name.");
            }

            $cdn = $item['cdn'] ?? null;
            if ($cdn !== null && (
                !is_string($cdn)
                || filter_var($cdn, FILTER_VALIDATE_URL) === false
                || strtolower((string) parse_url($cdn, PHP_URL_SCHEME)) !== 'https'
            )) {
                throw new \RuntimeException("The CDN URL for {$type} asset {$item['nickname']} must be a valid HTTPS URL.");
            }

            $definition = [
                'nickname' => $item['nickname'],
                'file' => $item['file'],
                'cdn' => $cdn,
                'default' => $item['default'] ?? false,
                'attributes' => $this->validateAttributes($item['attributes'] ?? [], $type, $item['nickname']),
            ];
            if (!is_bool($definition['default'])) {
                throw new \RuntimeException("The default flag for {$type} asset {$item['nickname']} must be boolean.");
            }

            if ($type === 'js') {
                $scriptType = $item['type'] ?? 'text/javascript';
                if (!is_string($scriptType)
                    || ($scriptType !== 'module' && preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#', $scriptType) !== 1)
                ) {
                    throw new \RuntimeException("Invalid script type for asset {$item['nickname']}.");
                }
                $definition['type'] = $scriptType;
            }

            $catalog[$item['nickname']] = $definition;
        }
        return $catalog;
    }

    private function validateAttributes(mixed $attributes, string $type, string $nickname): array
    {
        if (!is_array($attributes)) {
            throw new \RuntimeException("Attributes for {$type} asset {$nickname} must be an array.");
        }

        foreach ($attributes as $name => $value) {
            if (!is_string($name)
                || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1
                || str_starts_with(strtolower($name), 'on')
                || in_array(strtolower($name), ['src', 'href', 'type'], true)
                || (!is_bool($value) && !is_string($value) && !is_int($value))
            ) {
                throw new \RuntimeException("Invalid HTML attribute configured for {$type} asset {$nickname}.");
            }
        }
        return $attributes;
    }

    private function localUrl(string $asset): string
    {
        if ($asset === '' || str_contains($asset, "\0")) {
            throw new \InvalidArgumentException('Asset file names must be non-empty strings.');
        }

        $path = ltrim(str_replace('\\', '/', $asset), '/');
        if (str_starts_with($path, 'assets/')) {
            $path = substr($path, strlen('assets/'));
        }
        if ($path === '' || preg_match('#(^|/)\.\.?(/|$)#', $path) === 1 || preg_match('/^[A-Za-z0-9_.\/-]+$/', $path) !== 1) {
            throw new \InvalidArgumentException("Invalid public asset path: {$asset}");
        }

        $assetsRoot = BASE_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets';
        $root = realpath($assetsRoot);
        $file = realpath($assetsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        if ($root === false || $file === false || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException("Public asset does not exist: {$asset}");
        }

        return $this->request?->basePath() . '/assets/' . implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
