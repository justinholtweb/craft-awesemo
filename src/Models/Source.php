<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

use JustinHoltWeb\Awesemo\Services\Sources;

/**
 * Where Font Awesome comes from, resolved from settings into concrete URLs.
 *
 * Built by {@see Sources} and treated as immutable: everything
 * downstream — delivery, the catalogue key, class-name spelling, the health screen — reads this
 * one object, so there is exactly one answer to "which Font Awesome is this site on".
 */
class Source
{
    public function __construct(
        /** `cdn`, `kit`, `local` or `none`. */
        public string $type = 'cdn',
        /** What the settings asked for: `6`, `6.7.2`, `latest`. */
        public string $requestedVersion = '6',
        /** What that turned out to be, once something concrete has said so. May equal the request. */
        public string $version = '6',
        /** Major version, which is what decides class-name spelling. */
        public int $major = 6,
        /** @var string[] Stylesheets to load, in order. */
        public array $cssUrls = [],
        /** @var string[] Scripts to load (kits). */
        public array $jsUrls = [],
        /** @var string[] Candidate metadata URLs, best first. */
        public array $metadataUrls = [],
        /** @var string[] Candidate CSS URLs to parse when no metadata is available. */
        public array $cssParseUrls = [],
        /** @var array<string, string> URL → SRI hash, where one is published. */
        public array $integrity = [],
        /** Host to preconnect to, if any. */
        public ?string $preconnect = null,
        /** Human label for the CP: "Font Awesome 6 (Free, jsDelivr)". */
        public string $label = '',
        /** True when this source can produce SVG path data. */
        public bool $hasMetadata = false,
        /** Whether the resolved version is a guess rather than something a registry confirmed. */
        public bool $versionIsExact = false,
        /** @var string[] Anything the site owner should know, shown on the health screen. */
        public array $notes = [],
        /** What distinguishes this source from another of the same type: a kit code, a path. */
        public string $identity = '',
    ) {}

    /**
     * The catalogue key.
     *
     * Everything that changes *which icons exist* is in here, so switching version or kit builds
     * a new catalogue beside the old one rather than mutating it — and switching back is instant
     * instead of another download.
     *
     * Keyed on the version that was *asked for*, not the one that came back. `6` resolving to
     * 6.7.2 and later to 6.7.3 is the same catalogue slot, rebuilt; and the key has to be
     * computable before anything has resolved anything, because resolving is what reads the
     * catalogue.
     */
    public function getKey(): string
    {
        return self::keyFor($this->type, $this->requestedVersion, $this->identity);
    }

    public static function keyFor(string $type, string $requestedVersion, string $identity = ''): string
    {
        return substr(sha1(implode('|', [$type, $requestedVersion ?: '6', $identity])), 0, 12);
    }

    /**
     * What the control panel should load so the picker can actually draw icons.
     *
     * The CP has no Font Awesome of its own, and an icon picker that shows two thousand empty
     * squares is not a picker. Falls back to the CDN copy of the same version when the site
     * itself is not being served one — a kit's own script, a self-hosted path that only exists on
     * the front end, or a source of `none`.
     *
     * @return string[]
     */
    public function getCpCssUrls(): array
    {
        if ($this->cssUrls) {
            return $this->cssUrls;
        }

        $urls = [];

        foreach ($this->cssParseUrls as $url) {
            if (str_starts_with($url, 'https://')) {
                $urls[] = preg_replace('~\.css$~', '.min.css', $url) ?: $url;
            }
        }

        return $urls;
    }

    public function getIsDelivering(): bool
    {
        return $this->type !== 'none' && ($this->cssUrls || $this->jsUrls);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'requestedVersion' => $this->requestedVersion,
            'version' => $this->version,
            'major' => $this->major,
            'cssUrls' => $this->cssUrls,
            'jsUrls' => $this->jsUrls,
            'metadataUrls' => $this->metadataUrls,
            'label' => $this->label,
            'hasMetadata' => $this->hasMetadata,
            'versionIsExact' => $this->versionIsExact,
            'key' => $this->getKey(),
            'notes' => $this->notes,
        ];
    }
}
