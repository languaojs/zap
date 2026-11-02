<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

final class Response
{
    private array $headers;

    public function __construct(
        private string $content = '',
        private int $status = 200,
        array $headers = []
    ) {
        $this->headers = [];
        foreach ($headers as $name => $value) {
            $this->headers = self::validatedHeader($this->headers, (string) $name, (string) $value);
        }
    }

    public static function html(string $content, int $status = 200, array $headers = []): self
    {
        return new self($content, $status, array_merge(['Content-Type' => 'text/html; charset=UTF-8'], $headers));
    }

    public static function text(string $content, int $status = 200, array $headers = []): self
    {
        return new self($content, $status, array_merge(['Content-Type' => 'text/plain; charset=UTF-8'], $headers));
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return new self($json, $status, array_merge(['Content-Type' => 'application/json; charset=UTF-8'], $headers));
    }

    public static function xml(
        string|\SimpleXMLElement|array $data,
        int $status = 200,
        array $headers = [],
        string $root = 'root'
    ): self
    {
        if ($data instanceof \SimpleXMLElement) {
            $data = $data->asXML() ?: '';
        } elseif (is_array($data)) {
            self::assertXmlName($root);
            $data = '<?xml version="1.0" encoding="UTF-8"?>'
                . self::arrayToXml($data, $root);
        }
        return new self($data, $status, array_merge(['Content-Type' => 'application/xml; charset=UTF-8'], $headers));
    }

    /**
     * @param list<string|array{loc: string, lastmod?: string, changefreq?: string, priority?: int|float|string}> $urls
     */
    public static function sitemap(array $urls, int $status = 200, array $headers = []): self
    {
        if (count($urls) > 50000) {
            throw new \InvalidArgumentException('A sitemap cannot contain more than 50,000 URLs.');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($urls as $entry) {
            if (is_string($entry)) {
                $entry = ['loc' => $entry];
            }
            if (!is_array($entry) || !isset($entry['loc']) || !is_string($entry['loc'])) {
                throw new \InvalidArgumentException('Each sitemap entry must be a URL string or contain a string loc field.');
            }

            $location = self::escapeXml($entry['loc']);
            if (filter_var($entry['loc'], FILTER_VALIDATE_URL) === false
                || !in_array(strtolower((string) parse_url($entry['loc'], PHP_URL_SCHEME)), ['http', 'https'], true)
            ) {
                throw new \InvalidArgumentException('Sitemap loc values must be absolute HTTP or HTTPS URLs.');
            }

            $xml .= '<url><loc>' . $location . '</loc>';
            if (isset($entry['lastmod'])) {
                if (
                    !is_string($entry['lastmod'])
                    || preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2}))?$/D', $entry['lastmod']) !== 1
                ) {
                    throw new \InvalidArgumentException('Sitemap lastmod must use a W3C date or datetime format.');
                }
                try {
                    new \DateTimeImmutable($entry['lastmod']);
                } catch (\Exception $exception) {
                    throw new \InvalidArgumentException('Sitemap lastmod must be a valid date or datetime.', 0, $exception);
                }
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) {
                    throw new \InvalidArgumentException('Sitemap lastmod must be a valid date or datetime.');
                }
                $xml .= '<lastmod>' . self::escapeXml($entry['lastmod']) . '</lastmod>';
            }
            if (isset($entry['changefreq'])) {
                $frequencies = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];
                if (!is_string($entry['changefreq']) || !in_array($entry['changefreq'], $frequencies, true)) {
                    throw new \InvalidArgumentException('Sitemap changefreq must be a valid standard frequency.');
                }
                $xml .= '<changefreq>' . $entry['changefreq'] . '</changefreq>';
            }
            if (isset($entry['priority'])) {
                if (!is_numeric($entry['priority']) || (float) $entry['priority'] < 0 || (float) $entry['priority'] > 1) {
                    throw new \InvalidArgumentException('Sitemap priority must be a number between 0.0 and 1.0.');
                }
                $xml .= '<priority>' . number_format((float) $entry['priority'], 1, '.', '') . '</priority>';
            }
            $xml .= '</url>';
        }

        $xml .= '</urlset>';
        if (strlen($xml) > 52428800) {
            throw new \InvalidArgumentException('A sitemap cannot exceed 50 MB uncompressed.');
        }

        return new self($xml, $status, array_merge(['Content-Type' => 'application/xml; charset=UTF-8'], $headers));
    }

    public static function redirect(string $url, int $status = 302, array $headers = []): self
    {
        if (!in_array($status, [301, 302, 303, 307, 308], true)) {
            throw new \InvalidArgumentException('Redirect status must be 301, 302, 303, 307, or 308.');
        }
        if (str_contains($url, "\r") || str_contains($url, "\n")) {
            throw new \InvalidArgumentException('Redirect URL contains invalid characters.');
        }
        return new self('', $status, ['Location' => $url] + $headers);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers = self::validatedHeader($clone->headers, $name, $value);
        return $clone;
    }

    public function withStatus(int $status): self
    {
        if ($status < 100 || $status > 599) {
            throw new \InvalidArgumentException('HTTP status must be between 100 and 599.');
        }
        $clone = clone $this;
        $clone->status = $status;
        return $clone;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(?string $requestMethod = null): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        if (strtoupper((string) $requestMethod) !== 'HEAD') {
            echo $this->content;
        }
    }

    private static function validatedHeader(array $headers, string $name, string $value): array
    {
        if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/", $name) !== 1 || str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new \InvalidArgumentException('Invalid HTTP response header.');
        }
        $headers[$name] = $value;
        return $headers;
    }

    private static function arrayToXml(array $data, string $element): string
    {
        self::assertXmlName($element);
        if ($data === []) {
            return '<' . $element . '/>';
        }

        $xml = '<' . $element . '>';
        foreach ($data as $key => $value) {
            $childName = is_string($key) && !ctype_digit($key) ? $key : 'item';
            self::assertXmlName($childName);
            if (is_array($value)) {
                $xml .= self::arrayToXml($value, $childName);
            } elseif ($value === null) {
                $xml .= '<' . $childName . '/>';
            } elseif (is_scalar($value) || $value instanceof \Stringable) {
                $xml .= '<' . $childName . '>' . self::escapeXml((string) $value) . '</' . $childName . '>';
            } else {
                throw new \InvalidArgumentException('XML array values must be scalar, null, or nested arrays.');
            }
        }

        return $xml . '</' . $element . '>';
    }

    private static function assertXmlName(string $name): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Invalid XML element name: {$name}");
        }
    }

    private static function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
