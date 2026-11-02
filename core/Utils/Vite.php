<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

use Zap\Core\Http\Request;

final class Vite
{
    public static function render(array|string|null $entries = null): string
    {
        $configuration = config('vite');
        if (!is_array($configuration)) {
            throw new \RuntimeException('config/vite.php must return an array.');
        }
        if (($configuration['enabled'] ?? false) !== true) {
            return '';
        }

        $entries = $entries ?? ($configuration['inputs'] ?? []);
        $entries = is_string($entries) ? [$entries] : $entries;
        if (!is_array($entries) || $entries === []) {
            throw new \InvalidArgumentException('Vite entries must be a non-empty path or array of paths.');
        }
        foreach ($entries as $entry) {
            if (!is_string($entry) || preg_match('#^[A-Za-z0-9_./-]+$#', $entry) !== 1
                || str_contains($entry, '..') || str_starts_with($entry, '/')
            ) {
                throw new \InvalidArgumentException('Vite entry paths must be relative, normalized paths.');
            }
        }

        $hotFile = self::projectPath((string) ($configuration['hot_file'] ?? 'public/hot'));
        if (is_file($hotFile)) {
            return self::developmentTags($hotFile, $entries);
        }

        $publicRoot = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'public');
        $buildDirectory = self::projectPath((string) ($configuration['build_directory'] ?? 'public/build'));
        $manifestPath = self::projectPath((string) ($configuration['manifest'] ?? 'public/build/manifest.json'));
        $realBuildDirectory = realpath($buildDirectory);
        $realManifest = realpath($manifestPath);
        if ($publicRoot === false || $realBuildDirectory === false || $realManifest === false
            || !self::within($realBuildDirectory, $publicRoot)
            || !self::within($realManifest, $realBuildDirectory)
            || !is_file($realManifest)
        ) {
            throw new \RuntimeException('Vite is enabled but its build manifest is missing or outside public/build. Run npm run build.');
        }

        $manifest = json_decode((string) file_get_contents($realManifest), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest)) {
            throw new \RuntimeException('The Vite build manifest must contain a JSON object.');
        }

        $basePath = self::basePath();
        $seen = [];
        $tags = '';
        foreach ($entries as $entry) {
            if (!isset($manifest[$entry]) || !is_array($manifest[$entry])) {
                throw new \RuntimeException("Vite entry '{$entry}' is missing from the build manifest.");
            }
            $tags .= self::manifestTags($entry, $manifest, $realBuildDirectory, $basePath, $seen);
        }
        return $tags;
    }

    private static function developmentTags(string $hotFile, array $entries): string
    {
        $server = trim((string) file_get_contents($hotFile));
        $parts = parse_url($server);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/^[A-Za-z0-9.-]+$|^\[[0-9A-Fa-f:]+\]$/', $parts['host']) !== 1
            || (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535))
        ) {
            throw new \RuntimeException('The Vite hot file must contain a valid HTTP or HTTPS dev-server URL.');
        }
        $origin = $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . rtrim($parts['path'] ?? '', '/');
        $clientUrl = $origin . '/@vite/client';
        $tags = '<script type="module" src="' . self::escape($clientUrl) . '"></script>';
        foreach ($entries as $entry) {
            $url = $origin . '/' . ltrim($entry, '/');
            $tags .= '<script type="module" src="' . self::escape($url) . '"></script>';
        }
        return $tags;
    }

    private static function manifestTags(
        string $entry,
        array $manifest,
        string $buildDirectory,
        string $basePath,
        array &$seen
    ): string {
        if (isset($seen[$entry])) {
            return '';
        }
        $seen[$entry] = true;
        $chunk = $manifest[$entry];
        if (!isset($chunk['file']) || !is_string($chunk['file'])) {
            throw new \RuntimeException("Vite manifest entry '{$entry}' has no output file.");
        }

        $tags = '';
        foreach (($chunk['imports'] ?? []) as $import) {
            if (!is_string($import) || !isset($manifest[$import]) || !is_array($manifest[$import])) {
                throw new \RuntimeException("Vite manifest entry '{$entry}' contains an invalid import.");
            }
            $tags .= self::manifestTags($import, $manifest, $buildDirectory, $basePath, $seen);
            $importFile = $manifest[$import]['file'] ?? null;
            if (!is_string($importFile)) {
                throw new \RuntimeException("Vite imported entry '{$import}' has no output file.");
            }
            $tags .= '<link rel="modulepreload" href="'
                . self::escape(self::buildUrl($importFile, $buildDirectory, $basePath)) . '">';
        }

        foreach (($chunk['css'] ?? []) as $css) {
            if (!is_string($css)) {
                throw new \RuntimeException("Vite manifest entry '{$entry}' contains an invalid CSS path.");
            }
            if (!isset($seen['css:' . $css])) {
                $seen['css:' . $css] = true;
                $tags .= '<link rel="stylesheet" href="'
                    . self::escape(self::buildUrl($css, $buildDirectory, $basePath)) . '">';
            }
        }

        if (($chunk['isEntry'] ?? false) === true) {
            $tags .= '<script type="module" src="'
                . self::escape(self::buildUrl($chunk['file'], $buildDirectory, $basePath)) . '"></script>';
        }
        return $tags;
    }

    private static function buildUrl(string $file, string $buildDirectory, string $basePath): string
    {
        if (preg_match('#^[A-Za-z0-9_./-]+$#', $file) !== 1 || str_contains($file, '..') || str_starts_with($file, '/')) {
            throw new \RuntimeException("Invalid Vite build path: {$file}");
        }

        $root = realpath($buildDirectory);
        $asset = realpath($buildDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
        if ($root === false || $asset === false || !is_file($asset) || !self::within($asset, $root)) {
            throw new \RuntimeException("Vite build asset does not exist under the build directory: {$file}");
        }
        $publicRoot = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'public');
        if ($publicRoot === false || !self::within($root, $publicRoot) || $root === $publicRoot) {
            throw new \RuntimeException('Vite build directory must be inside a public subdirectory.');
        }
        $directory = str_replace(DIRECTORY_SEPARATOR, '/', substr($root, strlen(rtrim($publicRoot, '/\\')) + 1));
        return $basePath . '/' . $directory . '/' . implode('/', array_map('rawurlencode', explode('/', $file)));
    }

    private static function projectPath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('#(^|[\\\\/])\.\.?([\\\\/]|$)#', $path) === 1) {
            throw new \InvalidArgumentException('Vite configuration paths must be normalized project-relative paths.');
        }
        return BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
    }

    private static function basePath(): string
    {
        $container = $GLOBALS['zap_container'] ?? null;
        if ($container instanceof \Zap\Core\Container\Container && $container->has(Request::class)) {
            $request = $container->get(Request::class);
            if ($request instanceof Request) {
                return $request->basePath();
            }
        }
        return '';
    }

    private static function within(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
