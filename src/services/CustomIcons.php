<?php

namespace justinholtweb\awesemo\services;

use Craft;
use craft\helpers\Json;
use enshrined\svgSanitize\Sanitizer;
use justinholtweb\awesemo\helpers\Names;
use justinholtweb\awesemo\models\CustomIcon;
use justinholtweb\awesemo\models\IconDefinition;
use justinholtweb\awesemo\Plugin;
use justinholtweb\awesemo\records\CustomIconRecord;
use RuntimeException;
use yii\base\Component;

/**
 * The site's own icons.
 *
 * A logo, a product mark, the one glyph Font Awesome does not have — uploaded once and then
 * indistinguishable from any other icon at the call site. Kept in a plain table rather than in
 * project config: these are content, they arrive from a designer mid-sprint, and nobody wants a
 * deploy in order to add one.
 */
class CustomIcons extends Component
{
    /** @var array<string, CustomIcon|false>|null */
    private ?array $all = null;

    /** @return CustomIcon[] */
    public function all(): array
    {
        if ($this->all === null) {
            $this->all = [];

            foreach (CustomIconRecord::find()->orderBy(['name' => SORT_ASC])->all() as $record) {
                $icon = $this->toModel($record);
                $this->all[$icon->name] = $icon;
            }
        }

        return array_filter($this->all);
    }

    public function find(string $name): ?CustomIcon
    {
        $name = Names::normalizeName($name);

        return $name === '' ? null : ($this->all()[$name] ?? null);
    }

    public function findById(int $id): ?CustomIcon
    {
        foreach ($this->all() as $icon) {
            if ($icon->id === $id) {
                return $icon;
            }
        }

        return null;
    }

    /** @return IconDefinition[] */
    public function search(string $query = ''): array
    {
        $query = strtolower(trim($query));
        $matches = [];

        foreach ($this->all() as $icon) {
            if ($query === ''
                || str_contains($icon->name, $query)
                || str_contains(strtolower($icon->getLabel()), $query)
                || array_filter($icon->keywords, static fn($keyword) => str_contains($keyword, $query))
            ) {
                $matches[] = $icon->toDefinition();
            }
        }

        return $matches;
    }

    public function save(CustomIcon $icon, bool $runValidation = true): bool
    {
        if ($runValidation && !$icon->validate()) {
            return false;
        }

        $record = $icon->id ? CustomIconRecord::findOne($icon->id) : new CustomIconRecord();

        if ($record === null) {
            throw new RuntimeException('No custom icon with id ' . $icon->id . '.');
        }

        $record->name = $icon->name;
        $record->label = $icon->label;
        $record->keywords = Json::encode($icon->keywords);
        $record->width = $icon->width;
        $record->height = $icon->height;
        $record->body = $icon->body;
        $record->save(false);

        $icon->id = $record->id;
        $icon->uid = $record->uid;
        $this->all = null;

        // A custom icon is part of the SVG surface, so anything cached from it is now wrong.
        Plugin::getInstance()->svg->forgetSubset();

        return true;
    }

    public function delete(int $id): bool
    {
        $record = CustomIconRecord::findOne($id);

        if ($record === null) {
            return false;
        }

        $record->delete();
        $this->all = null;
        Plugin::getInstance()->svg->forgetSubset();

        return true;
    }

    /**
     * Take an uploaded or pasted SVG document and keep only what an icon needs.
     *
     * Sanitising is not optional: an SVG is a document that can carry script, external
     * references and event handlers, and this one is about to be inlined into every page that
     * uses the icon. Craft already ships `enshrined/svg-sanitize` for asset uploads, so this uses
     * the same sanitiser rather than a hand-rolled allowlist — with a conservative fallback if it
     * ever stops being there.
     *
     * @return array{width: int, height: int, body: string}
     */
    public function parseSvg(string $svg): array
    {
        $svg = trim($svg);

        if ($svg === '' || !str_contains($svg, '<svg')) {
            throw new RuntimeException(Craft::t('awesemo', 'That is not an SVG.'));
        }

        if (class_exists(Sanitizer::class)) {
            $sanitizer = new Sanitizer();
            $sanitizer->minify(true);
            $sanitized = $sanitizer->sanitize($svg);

            if (is_string($sanitized) && $sanitized !== '') {
                $svg = $sanitized;
            }
        }

        // Belt and braces, and the whole of the fallback: anything that executes, loads or
        // navigates comes out, whatever the sanitiser did or did not do.
        $svg = preg_replace('~<(script|foreignObject|iframe|use|image|a)\b[^>]*>.*?</\1>~is', '', $svg) ?? $svg;
        $svg = preg_replace('~<(script|foreignObject|iframe|image|use)\b[^>]*/?>~i', '', $svg) ?? $svg;
        $svg = preg_replace('~\s(on\w+|xlink:href|href)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $svg) ?? $svg;

        if (!preg_match('~<svg\b([^>]*)>(.*)</svg>~is', $svg, $match)) {
            throw new RuntimeException(Craft::t('awesemo', 'That SVG has no readable contents.'));
        }

        $attributes = $match[1];
        $body = trim($match[2]);

        if ($body === '') {
            throw new RuntimeException(Craft::t('awesemo', 'That SVG is empty.'));
        }

        $width = 512;
        $height = 512;

        if (preg_match('/viewBox\s*=\s*["\']([^"\']+)["\']/i', $attributes, $viewBox)) {
            $parts = preg_split('/[\s,]+/', trim($viewBox[1]));

            if (is_array($parts) && count($parts) === 4) {
                $width = (int)round((float)$parts[2]);
                $height = (int)round((float)$parts[3]);
            }
        } elseif (preg_match('/\bwidth\s*=\s*["\']?([\d.]+)/i', $attributes, $w)
            && preg_match('/\bheight\s*=\s*["\']?([\d.]+)/i', $attributes, $h)
        ) {
            $width = (int)round((float)$w[1]);
            $height = (int)round((float)$h[1]);
        }

        // A hard-coded fill on the root is the usual reason an uploaded icon ignores `color` —
        // strip it from children too, so `currentColor` on the wrapper actually wins.
        $body = preg_replace('~\s(fill|stroke)\s*=\s*["\'](?!none)[^"\']*["\']~i', '', $body) ?? $body;

        return [
            'width' => max(1, $width),
            'height' => max(1, $height),
            'body' => $body,
        ];
    }

    private function toModel(CustomIconRecord $record): CustomIcon
    {
        $icon = new CustomIcon();
        $icon->id = (int)$record->id;
        $icon->name = (string)$record->name;
        $icon->label = (string)$record->label;
        $icon->setKeywords(Json::decodeIfJson((string)$record->keywords) ?: []);
        $icon->width = (int)$record->width;
        $icon->height = (int)$record->height;
        $icon->body = (string)$record->body;
        $icon->uid = $record->uid;
        $icon->dateCreated = (string)$record->dateCreated;
        $icon->dateUpdated = (string)$record->dateUpdated;

        return $icon;
    }
}
