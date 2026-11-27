<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use Illuminate\Http\Request;
use JustinHoltWeb\Awesemo\Http\Controllers\Concerns\RendersScreens;
use JustinHoltWeb\Awesemo\Jobs\ScanUsage;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\t;

/**
 * Which icons the site uses and where, and the subset sprite built from that.
 */
class UsageController
{
    use RendersScreens;
    use RespondsWithFlash;

    /** How many places to list per icon before "+n more". */
    private const int PLACES_SHOWN = 6;

    public function index(): CpScreenResponse
    {
        $plugin = Plugin::getInstance();
        $usage = $plugin->usage->cached();
        $spriteFile = $plugin->svg->spriteFile();
        $rows = [];

        foreach ((array) ($usage['icons'] ?? []) as $key => $entry) {
            $known = (bool) ($entry['known'] ?? false);
            $places = array_values((array) ($entry['places'] ?? []));

            try {
                $html = $known ? (string) $plugin->icons->render((string) $key) : '';
            } catch (Throwable) {
                $html = '';
            }

            $rows[] = [
                'key' => (string) $key,
                'known' => $known,
                'written' => (string) ($entry['written'] ?? $entry['name'] ?? $key),
                'count' => (int) ($entry['count'] ?? 0),
                'html' => $html,
                'places' => array_slice($places, 0, self::PLACES_SHOWN),
                'more' => max(0, count($places) - self::PLACES_SHOWN),
            ];
        }

        return new CpScreenResponse()
            ->title(t('Usage', category: 'awesemo'))
            ->selectedSubnavItem('usage')
            ->contentTemplate('awesemo/usage/_index', [
                'usage' => $usage,
                'rows' => $rows,
                'canManage' => $this->canManage(),
                'sprite' => [
                    'built' => $spriteFile !== null,
                    'builtAt' => $spriteFile !== null ? filemtime($spriteFile) : null,
                    'bytes' => $spriteFile !== null ? filesize($spriteFile) : 0,
                    'url' => $plugin->svg->getSpriteUrl(),
                ],
                'mode' => $plugin->getSettings()->mode,
                'cssUrls' => $this->screenCss(),
            ]);
    }

    /**
     * POST — walk the templates and the content. Not cheap on a big site, so it is queued; `now=1`
     * runs it in the request for a site with no queue runner.
     */
    public function scan(Request $request): Response
    {
        if (! $request->boolean('now')) {
            ScanUsage::dispatch($request->boolean('sprite'));

            return $this->asSuccess(
                t('Scanning in the background. Reload this page in a moment to see the results.', category: 'awesemo'),
                ['queued' => true],
                cp_url('awesemo/usage'),
            );
        }

        $result = Plugin::getInstance()->usage->scan();

        return $this->asSuccess(
            t('{icons} icons found across {templates} templates and {elements} entries.', [
                'icons' => count($result['icons']),
                'templates' => $result['templates'],
                'elements' => $result['elements'],
            ], category: 'awesemo'),
            ['scannedAt' => $result['scannedAt']],
            cp_url('awesemo/usage'),
        );
    }

    /** POST — build a sprite holding exactly what the scan found. Quick, so it runs here. */
    public function sprite(): Response
    {
        $result = Plugin::getInstance()->svg->buildSprite();

        if ($result['icons'] === 0) {
            return $this->asFailure(t('Nothing to put in a sprite. Scan usage first, and check the catalogue has SVG path data.', category: 'awesemo'));
        }

        return $this->asSuccess(
            t('Sprite built: {icons} icons, {size} KB.', [
                'icons' => $result['icons'],
                'size' => number_format($result['bytes'] / 1024, 1),
            ], category: 'awesemo'),
            $result,
            cp_url('awesemo/usage'),
        );
    }
}
