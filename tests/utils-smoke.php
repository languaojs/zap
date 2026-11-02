<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Container\Container;
use Zap\Core\Http\Request;
use Zap\Core\Http\Response;
use Zap\Core\Http\Router;
use Zap\Core\Utils\ArrayEngine;
use Zap\Core\Utils\Cleaner;
use Zap\Core\Utils\DateUtil;
use Zap\Core\Utils\Email;
use Zap\Core\Utils\File;
use Zap\Core\Utils\Flasher;
use Zap\Core\Utils\Hasher;
use Zap\Core\Utils\Security;
use Zap\Core\Utils\SessionManager;
use Zap\Core\Utils\Validator;

require dirname(__DIR__) . '/bootstrap/boot.php';

set_env('APP_KEY', str_repeat('test-key-', 5));
set_env('APP_TIMEZONE', 'UTC');
$GLOBALS['zap_container'] = new Container();
$router = new Router($GLOBALS['zap_container']);
$GLOBALS['zap_router'] = $router;
$GLOBALS['zap_container']->instance(
    Request::class,
    new Request([], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTP_HOST' => 'localhost'])
);

$file = app(File::class);
check($file instanceof File, 'File should resolve without requiring an active request host during construction.');
check(str_starts_with($file->get_media('missing.png') ?? '', 'http://localhost/media/'), 'Media URLs should use the active app base URL.');

$scratch = 'storage/.utils-smoke-' . bin2hex(random_bytes(6));
$write = File::put($scratch . '/sample.txt', 'utility data');
check($write['error'] === 0, 'File should write beneath an allowed storage root.');
check(File::get($scratch . '/sample.txt')['data'] === 'utility data', 'File should read a file beneath an allowed storage root.');
check(File::get('../../composer.json')['error'] === 1, 'File should reject paths outside configured roots.');
check(File::delete_file($scratch . '/sample.txt')['error'] === 0, 'File should delete a file beneath an allowed storage root.');
rmdir(BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $scratch));

$manager = app(SessionManager::class);
check($manager instanceof SessionManager, 'SessionManager should resolve through the app container.');
$manager->set('utility-smoke', ['ready' => true]);
check($manager->getVal('utility-smoke', 'ready') === true, 'SessionManager should encrypt and retrieve session values.');
$tokenSecurity = new Security();
$token = $tokenSecurity->generate_token();
check($tokenSecurity->validate_token_ajax($token), 'Security should validate a generated session token.');
$flash = new Flasher();
$flash->set('success', 'Test', '<safe>');
ob_start();
$flash->flash();
$flashOutput = (string) ob_get_clean();
check(str_contains($flashOutput, '&lt;safe&gt;'), 'Flasher should escape message content.');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

check(DateUtil::toDateTime('2026-01-01 00:00:00')->getTimezone()->getName() === 'UTC', 'DateUtil should use APP_TIMEZONE.');
$array = new ArrayEngine([1, 2, 3]);
check($array->map(static fn (int $value): int => $value * 2)->sum() === 12, 'ArrayEngine should remain usable without external framework dependencies.');
$nestedArray = new ArrayEngine(['mail' => ['host' => 'smtp.example.com'], 'enabled' => false, 'nullable' => null]);
check($nestedArray->getDot('mail.host') === 'smtp.example.com', 'ArrayEngine should retrieve nested values using dot paths.');
check($nestedArray->getDot('mail.port', 587) === 587, 'ArrayEngine getDot should return its default for missing paths.');
check($nestedArray->getDot('enabled', true) === false && $nestedArray->getDot('nullable', 'fallback') === null, 'ArrayEngine getDot should preserve false and null values.');
$nestedArray->setDot('mail.port', 587)->setDot('mail.auth.user', 'zap');
check($nestedArray->getDot('mail.port') === 587 && $nestedArray->getDot('mail.auth.user') === 'zap', 'ArrayEngine setDot should create nested paths and remain chainable.');
check(Validator::make(['email' => 'user@example.com'], ['email' => 'required|email'])->passes(), 'Validator should run its fluent factory workflow.');
$hasher = new Hasher();
check($hasher->verify($hasher->hash('utility-password'), 'utility-password'), 'Hasher should hash and verify passwords.');
check(app(Email::class) instanceof Email, 'Email should resolve using the app email configuration.');
$cleaner = new Cleaner();
check($cleaner instanceof Cleaner, 'Cleaner should use the current storage path defaults.');
set_env('VITE_ENABLED', false);
check(vite() === '', 'Vite should be optional when disabled.');

$xmlResponse = Response::xml([
    'title' => 'Zap & Framework',
    'items' => ['first', 'second'],
    'empty' => null,
], 201, [], 'response');
check(
    str_contains($xmlResponse->content(), '<response><title>Zap &amp; Framework</title><items><item>first</item><item>second</item></items><empty/></response>'),
    'Response::xml should serialize nested arrays and escape text.'
);
check($xmlResponse->status() === 201, 'Array XML responses should preserve the requested status code.');
$sitemapResponse = Response::sitemap([
    'https://example.com/',
    [
        'loc' => 'https://example.com/about?a=1&b=2',
        'lastmod' => '2026-10-06',
        'changefreq' => 'monthly',
        'priority' => 0.8,
    ],
]);
check(
    str_contains($sitemapResponse->content(), '<loc>https://example.com/about?a=1&amp;b=2</loc>')
        && str_contains($sitemapResponse->content(), '<priority>0.8</priority>'),
    'Response::sitemap should generate escaped standard sitemap XML.'
);
check($sitemapResponse->headers()['Content-Type'] === 'application/xml; charset=UTF-8', 'Sitemaps should use the XML response content type.');
try {
    Response::sitemap([['loc' => 'https://example.com/', 'lastmod' => '2026-99-99']]);
    throw new RuntimeException('Sitemap should reject invalid lastmod dates.');
} catch (InvalidArgumentException) {
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

echo "Utility smoke checks passed.\n";
