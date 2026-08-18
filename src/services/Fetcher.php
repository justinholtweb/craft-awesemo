<?php

namespace justinholtweb\awesemo\services;

use Craft;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use justinholtweb\awesemo\Plugin;
use RuntimeException;
use yii\base\Component;

/**
 * The only thing in Awesemo that opens an outbound connection.
 *
 * Everything it fetches is a file from a package registry, so the guard is simple and absolute:
 * a fixed host allowlist that no setting can extend, HTTPS only, redirects followed only within
 * that allowlist, and a size cap. There is no code path here that takes a URL from a request.
 */
class Fetcher extends Component
{
    /** @var string[] */
    public const ALLOWED_HOSTS = [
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
        if (!preg_match('~^https?://~i', $url)) {
            return $this->readFile($url);
        }

        $this->assertAllowed($url);

        try {
            $client = Craft::createGuzzleClient([
                RequestOptions::TIMEOUT => $this->timeout,
                RequestOptions::CONNECT_TIMEOUT => 10,
                RequestOptions::HTTP_ERRORS => true,
                RequestOptions::HEADERS => [
                    'User-Agent' => 'Awesemo/' . (Plugin::getInstance()?->getVersion() ?? '1.0') . ' (Craft CMS)',
                    'Accept' => 'application/json, text/css, */*',
                ],
                RequestOptions::ALLOW_REDIRECTS => [
                    'max' => 5,
                    'strict' => true,
                    'referer' => false,
                    'protocols' => ['https'],
                    // Every hop is re-checked, so a redirect cannot walk off the allowlist.
                    'on_redirect' => function($request, $response, $uri) {
                        $this->assertAllowed((string)$uri);
                    },
                ],
                RequestOptions::STREAM => true,
            ]);

            $response = $client->get($url);
            $length = (int)($response->getHeaderLine('Content-Length') ?: 0);

            if ($length > $this->maxBytes) {
                throw new RuntimeException("That file is {$length} bytes, which is past the cap.");
            }

            $body = $response->getBody();
            $content = '';

            while (!$body->eof()) {
                $content .= $body->read(262144);

                if (strlen($content) > $this->maxBytes) {
                    $body->close();

                    throw new RuntimeException('That file is past the size cap.');
                }
            }

            return $content;
        } catch (GuzzleException $e) {
            throw new RuntimeException('Could not fetch ' . $url . ': ' . $e->getMessage(), 0, $e);
        }
    }

    /** True if the URL answers at all — used by the health screen, never trusted for content. */
    public function reachable(string $url): bool
    {
        if (!preg_match('~^https?://~i', $url)) {
            return is_file($url) && is_readable($url);
        }

        try {
            $this->assertAllowed($url);

            $client = Craft::createGuzzleClient([
                RequestOptions::TIMEOUT => 10,
                RequestOptions::CONNECT_TIMEOUT => 5,
                RequestOptions::HTTP_ERRORS => false,
            ]);

            return $client->head($url)->getStatusCode() < 400;
        } catch (\Throwable) {
            return false;
        }
    }

    private function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($scheme !== 'https') {
            throw new RuntimeException('Only https is fetched, and that was ' . ($scheme ?: 'no scheme') . '.');
        }

        if (!in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new RuntimeException($host . ' is not a Font Awesome distribution host.');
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
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('No readable file at ' . $path . '.');
        }

        if (filesize($path) > $this->maxBytes) {
            throw new RuntimeException('That file is past the size cap.');
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException('Could not read ' . $path . '.');
        }

        return $content;
    }
}
