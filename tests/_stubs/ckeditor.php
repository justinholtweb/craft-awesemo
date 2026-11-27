<?php

/**
 * Stand-ins for the CKEditor 6 classes `RichText\CkeditorIntegration` uses, for PHPStan only.
 * CKEditor is optional and isn't a dev dependency; at runtime the integration does nothing unless
 * the real classes exist. Each mirrors the real signature (craftcms/ckeditor 6.0.0-beta.1).
 */

namespace CraftCms\Ckeditor\Data {
    if (! class_exists(CkeditorPackage::class)) {
        class CkeditorPackage
        {
            /**
             * @param  string[]  $pluginNames
             * @param  string[]  $toolbarItems
             * @param  string[]  $styles
             */
            public function __construct(
                public string $namespace,
                public string $url,
                public array $pluginNames = [],
                public array $toolbarItems = [],
                public array $styles = [],
                public ?string $translationsPath = null,
                public ?string $translationsUrl = null,
            ) {}
        }
    }
}

namespace CraftCms\Ckeditor\Support {
    use CraftCms\Ckeditor\Data\CkeditorPackage;

    if (! class_exists(CkeditorAssets::class)) {
        class CkeditorAssets
        {
            public function registerPackage(CkeditorPackage $package): void {}

            /** @return array<string, CkeditorPackage> */
            public function getPackages(): array
            {
                return [];
            }
        }
    }
}

namespace CraftCms\Ckeditor\Events {
    use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

    if (! class_exists(HtmlSanitizerConfigResolving::class)) {
        class HtmlSanitizerConfigResolving
        {
            public function __construct(
                public readonly object $field,
                public HtmlSanitizerConfig $config,
            ) {}
        }
    }
}
