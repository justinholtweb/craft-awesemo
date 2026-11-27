<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JustinHoltWeb\Awesemo\Plugin;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;

/**
 * The only thing in Awesemo that opens an outbound connection, through Laravel's HTTP client.
 *
 * Everything it fetches is a file from a package registry, so the guard is simple and absolute:
 * a fixed host allowlist that no setting can extend, HTTPS only, redirects followed only within
 * that allowlist, and a size cap. There is no code path here that takes a URL from a request.
 * Connection failures are retried twice; an HTTP error is not, because a 404 from a CDN is an
 * answer.
 */
class Fetcher
{
    /** @var string[] */
    public const array ALLOWED_HOSTS = [
        'cdn.jsdelivr.net',
        'data.jsdelivr.com',
        'cdnjs.cloudflare.com',
        'api.cdnjs.com',
        'use.fontawesome.com',
        'kit.fontawesome.com',
        'site-assets.fontawesome.com',
    ];

    /** Metadata files are megabytes; anything past this is not a metadata file. */
    public int $maxBytes = 33554432;

    public int $timeout = 20;

    /** Fetch a URL, or read a local path. Callers pass both, so both live behind one method. */
    public function get(string $url): string
    {
        if (! preg_match('~^https?://~i', $url)) {
            return $this->readFile($url);
        }

        $this->assertAllowed($url);

        try {
            $response = Http::withOptions([
                'stream' => true,
                'allow_redirects' => [
                    'max' => 5,
                    'strict' => true,
                    'referer' => false,
                    'protocols' => ['https'],
                    // Every hop is re-checked, so a redirect cannot walk off the allowlist.
                    'on_redirect' => function ($request, $response, UriInterface $uri): void {
                        $this->assertAllowed((string) $uri);
                    },
                ],
            ])
                ->timeout($this->timeout)
                ->connectTimeout(10)
                ->withUserAgent('Awesemo/'.$this->version().' (Craft CMS)')
                ->accept('application/json, text/css, */*')
                ->retry(2, 250, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get($url);
        } catch (Throwable $e) {
            throw new RuntimeException('Could not fetch '.$url.': '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new RuntimeException('Could not fetch '.$url.': HTTP '.$response->status().'.');
        }

        $length = (int) ($response->header('Content-Length') ?: 0);

        if ($length > $this->maxBytes) {
            throw new RuntimeException("That file is {$length} bytes, which is past the cap.");
        }

        $body = $response->toPsrResponse()->getBody();
        $content = '';

        while (! $body->eof()) {
            $content .= $body->read(262144);

            if (strlen($content) > $this->maxBytes) {
                $body->close();

                throw new RuntimeException('That file is past the size cap.');
            }
        }

        return $content;
    }

    /** True if the URL answers at all — used by the health screen, never trusted for content. */
    public function reachable(string $url): bool
    {
        if (! preg_match('~^https?://~i', $url)) {
            return is_file($url) && is_readable($url);
        }

        try {
            $this->assertAllowed($url);

            return Http::timeout(10)->connectTimeout(5)
                ->withOptions(['allow_redirects' => false])
                ->head($url)
                ->status() < 400;
        } catch (Throwable) {
            return false;
        }
    }

    private function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($scheme !== 'https') {
            throw new RuntimeException('Only https is fetched, and that was '.($scheme ?: 'no scheme').'.');
        }

        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new RuntimeException($host.' is not a Font Awesome distribution host.');
        }
    }

    private function version(): string
    {
        try {
            return (string) Plugin::getInstance()->version;
        } catch (Throwable) {
            return '6';
        }
    }

    /**
     * A self-hosted package is read straight off disk.
     *
     * The path comes from a plugin setting, which only an admin can write — the same admin who
     * can already write templates — so this is a readability check, not a boundary.
     */
    private function readFile(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('No readable file at '.$path.'.');
        }

        if (filesize($path) > $this->maxBytes) {
            throw new RuntimeException('That file is past the size cap.');
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException('Could not read '.$path.'.');
        }

        return $content;
    }
}
