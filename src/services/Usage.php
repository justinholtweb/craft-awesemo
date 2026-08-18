<?php

namespace justinholtweb\awesemo\services;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\Json;
use justinholtweb\awesemo\helpers\Names;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\UsageEntry;
use justinholtweb\awesemo\Plugin;
use yii\base\Component;

/**
 * Which icons this site actually uses, and where.
 *
 * Three things need this and none of them can guess: the sprite builder (what to put in it), the
 * health screen (which names resolve to nothing), and the person who has to answer "can we drop
 * the brands stylesheet".
 *
 * Two places are searched — templates on disk and element content in the database — because those
 * are the two places an icon name can be written in a Craft site.
 */
class Usage extends Component
{
    /** Element rows are read in batches; a big site has a lot of content and this is a scan. */
    public int $batchSize = 500;

    /** How many places to remember per icon. Enough to answer "where", not a second database. */
    public int $maxPlacesPerIcon = 25;

    /**
     * @return array{
     *     icons: array<string, array{name: string, style: string, count: int, known: bool, places: array}>,
     *     unknown: string[],
     *     templates: int,
     *     elements: int,
     *     scannedAt: int
     * }
     */
    public function scan(bool $save = true): array
    {
        $found = [];
        $templates = $this->scanTemplates($found);
        $elements = $this->scanContent($found);
        $unknown = [];

        ksort($found);

        foreach ($found as $key => $entry) {
            if (!$entry['known']) {
                $unknown[] = $entry['name'];
            }
        }

        $result = [
            'icons' => $found,
            'unknown' => array_values(array_unique($unknown)),
            'templates' => $templates,
            'elements' => $elements,
            'scannedAt' => time(),
        ];

        if ($save) {
            file_put_contents($this->filePath(), Json::encode($result));
        }

        return $result;
    }

    public function cached(): ?array
    {
        $file = $this->filePath();

        if (!is_file($file)) {
            return null;
        }

        $decoded = Json::decodeIfJson((string)file_get_contents($file));

        return is_array($decoded) ? $decoded : null;
    }

    /** @return string[] */
    public function cachedKeys(): array
    {
        $cached = $this->cached();

        if ($cached === null) {
            return [];
        }

        return array_keys(array_filter(
            $cached['icons'] ?? [],
            static fn($entry) => (bool)($entry['known'] ?? false),
        ));
    }

    public function clear(): void
    {
        @unlink($this->filePath());
    }

    // -------------------------------------------------------------------------

    private function scanTemplates(array &$found): int
    {
        $path = Craft::$app->getPath()->getSiteTemplatesPath();

        if (!is_dir($path)) {
            return 0;
        }

        $files = FileHelper::findFiles($path, [
            'only' => ['*.twig', '*.html', '*.htm'],
            'except' => ['/node_modules/', '/vendor/'],
        ]);

        foreach ($files as $file) {
            $contents = (string)@file_get_contents($file);

            if ($contents === '' || !str_contains($contents, 'fa')) {
                continue;
            }

            $relative = ltrim(str_replace($path, '', $file), '/\\');

            foreach ($this->namesIn($contents) as $written => $count) {
                $this->record($found, (string)$written, new UsageEntry(
                    type: 'template',
                    location: $relative,
                    label: $relative,
                    count: $count,
                ));
            }
        }

        return count($files);
    }

    /**
     * Element content, straight off `elements_sites.content`.
     *
     * Reading the JSON column rather than loading elements: this has to cover rich text written
     * in CKEditor, Icon fields, plain-text fields somebody pasted a class name into, and Matrix
     * blocks four levels down — and the column holds all of it, already flattened.
     */
    private function scanContent(array &$found): int
    {
        $db = Craft::$app->getDb();

        if (!$db->tableExists('{{%elements_sites}}')) {
            return 0;
        }

        $query = (new \craft\db\Query())
            ->select(['id', 'elementId', 'siteId', 'content'])
            ->from('{{%elements_sites}}')
            ->where(['like', 'content', 'fa-'])
            ->orderBy(['id' => SORT_ASC]);

        $scanned = 0;
        $labels = [];

        foreach ($query->batch($this->batchSize) as $rows) {
            foreach ($rows as $row) {
                $content = (string)($row['content'] ?? '');
                $scanned++;

                if ($content === '') {
                    continue;
                }

                $names = $this->namesIn($content);

                if (!$names) {
                    continue;
                }

                $elementId = (int)$row['elementId'];
                $label = $labels[$elementId] ??= $this->labelFor($elementId, (int)$row['siteId']);

                foreach ($names as $written => $count) {
                    $this->record($found, (string)$written, new UsageEntry(
                        type: 'content',
                        location: (string)$elementId,
                        label: $label['label'],
                        url: $label['url'],
                        count: $count,
                    ));
                }
            }
        }

        return $scanned;
    }

    /**
     * Every icon reference in a blob of text, as `written form => times seen`.
     *
     * Three shapes, because there are three ways an icon gets into a Craft site: a class
     * attribute an author or a developer wrote, an Awesemo field's stored JSON, and a Twig call.
     *
     * @return array<string, int>
     */
    public function namesIn(string $text): array
    {
        $found = [];

        // 1. Class strings: `fa-solid fa-user`, `fas fa-user`, `fa fa-user`.
        if (preg_match_all('~\b(fa[bsrltd]{0,3}|fa-(?:solid|regular|light|thin|duotone|brands|sharp|sharp-duotone))\b((?:\s|\\\\?["\'])[^"\'<>]{0,120})~i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if (!preg_match('~\bfa-([a-z0-9][a-z0-9-]*)~i', $match[2], $name)) {
                    continue;
                }

                $written = $match[1] . ' fa-' . strtolower($name[1]);
                $found[$written] = ($found[$written] ?? 0) + 1;
            }
        }

        // 2. An Awesemo field value, which is JSON and may be escaped inside another JSON string.
        if (preg_match_all('~\\\\?"name\\\\?"\s*:\s*\\\\?"([a-z0-9][a-z0-9-]*)\\\\?"\s*,\s*\\\\?"style\\\\?"\s*:\s*\\\\?"([a-z]+)\\\\?"~i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $written = strtolower($match[2]) . ':' . strtolower($match[1]);
                $found[$written] = ($found[$written] ?? 0) + 1;
            }
        }

        // 3. Twig: `awesemo('user')`, `craft.awesemo.icon('brands:github')`, `'user'|awesemo`.
        if (preg_match_all('~(?:awesemo|icon)\s*\(\s*[\'"]([^\'"]{1,80})[\'"]|[\'"]([^\'"]{1,80})[\'"]\s*\|\s*awesemo~i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $written = trim($match[1] ?: ($match[2] ?? ''));

                if ($written !== '') {
                    $found[$written] = ($found[$written] ?? 0) + 1;
                }
            }
        }

        return $found;
    }

    private function record(array &$found, string $written, UsageEntry $place): void
    {
        $parsed = Names::parse($written);

        if ($parsed['name'] === '') {
            return;
        }

        // Resolved, so `fa fa-thumbs-o-up` and `fa-regular fa-thumbs-up` are one row and not two
        // — and so an unknown name is recorded under what the author wrote, which is the thing
        // they have to go and fix.
        $icon = Plugin::getInstance()->icons->resolve($written, false);
        $known = $icon !== null;
        $key = $icon?->getKey() ?? ($parsed['style'] ?? 'solid') . ':' . $parsed['name'];

        if (!isset($found[$key])) {
            $found[$key] = [
                'name' => $icon?->name ?? $parsed['name'],
                'style' => $icon?->style ?? ($parsed['style'] ?? 'solid'),
                'written' => $written,
                'count' => 0,
                'known' => $known,
                'places' => [],
            ];
        }

        $found[$key]['count'] += $place->count;

        if (count($found[$key]['places']) < $this->maxPlacesPerIcon) {
            $found[$key]['places'][] = $place->toArray();
        }
    }

    /** @return array{label: string, url: ?string} */
    private function labelFor(int $elementId, int $siteId): array
    {
        $element = Craft::$app->getElements()->getElementById($elementId, null, $siteId);

        if ($element === null) {
            return ['label' => Craft::t('awesemo', 'Element {id}', ['id' => $elementId]), 'url' => null];
        }

        return [
            'label' => (string)$element,
            'url' => $element->getCpEditUrl(),
        ];
    }

    private function filePath(): string
    {
        return Plugin::getInstance()->catalog->getStoragePath() . DIRECTORY_SEPARATOR . 'usage.json';
    }
}
