<?php

namespace justinholtweb\awesemo\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\awesemo\Plugin;
use yii\console\ExitCode;

/**
 * `php craft awesemo/catalog/…`
 *
 * The catalogue is derived data, so it belongs in a deploy script rather than in a backup: build
 * it after a version bump, and the site knows what icons exist again.
 */
class CatalogController extends Controller
{
    /** Rebuild even when a catalogue for this source already exists. */
    public bool $force = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), $actionID === 'build' ? ['force'] : []);
    }

    /** Download the icon list for the configured source and write the catalogue. */
    public function actionBuild(): int
    {
        $plugin = Plugin::getInstance();
        $source = $plugin->sources->getSource();

        $this->stdout("Source: {$source->label}\n");

        try {
            $result = $plugin->catalog->build(null, $this->force);
        } catch (\Throwable $e) {
            $this->stderr('Failed: ' . $e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }

        if ($result['skipped'] ?? false) {
            $this->stdout("Already built — pass --force to rebuild.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        $this->stdout(sprintf(
            "Catalogued %d icons from Font Awesome %s (%d aliases, %d legacy shims, %s path data).\n",
            $result['icons'],
            $result['version'],
            $result['aliases'],
            $result['shims'],
            $result['hasPaths'] ? 'with' : 'no',
        ), Console::FG_GREEN);

        return ExitCode::OK;
    }

    /** What is in the catalogue right now. */
    public function actionInfo(): int
    {
        $plugin = Plugin::getInstance();
        $info = $plugin->catalog->info();
        $source = $plugin->sources->getSource();

        foreach ([
            'Source' => $source->label,
            'Version asked for' => $source->requestedVersion,
            'Version live' => $info['version'] ?: $source->version,
            'Catalogue' => $info['built'] ? 'built ' . date('Y-m-d H:i', (int)$info['builtAt']) : 'not built',
            'Icons' => (string)$info['icons'],
            'Aliases' => (string)$info['aliases'],
            'Legacy shims' => (string)$info['shims'],
            'Style data' => $info['built'] ? ($info['hasStyleData'] ? 'from metadata' : 'inferred from CSS') : '—',
            'SVG path data' => $info['hasPaths'] ? 'yes' : 'no',
            'Built from' => $info['from'] ?: '—',
            'Render mode' => $plugin->getSettings()->mode,
            'Delivery' => $plugin->getSettings()->delivery,
        ] as $label => $value) {
            $this->stdout(str_pad($label, 20) . $value . "\n");
        }

        foreach ($source->notes as $note) {
            $this->stdout("\nNote: " . $note . "\n", Console::FG_YELLOW);
        }

        return ExitCode::OK;
    }

    /** Look an icon up the way a template would. */
    public function actionSearch(string $query = ''): int
    {
        $results = Plugin::getInstance()->icons->search($query, [], 25);

        if (!$results['icons']) {
            $this->stdout("Nothing matched.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        foreach ($results['icons'] as $definition) {
            $this->stdout(sprintf(
                "%-32s %-28s %s\n",
                $definition->name,
                implode(', ', $definition->styles),
                $definition->getLabel(),
            ));
        }

        $this->stdout(sprintf("\n%d of %d shown.\n", count($results['icons']), $results['total']));

        return ExitCode::OK;
    }

    /** Delete the catalogue for the current source. */
    public function actionClear(): int
    {
        Plugin::getInstance()->catalog->clear();
        $this->stdout("Cleared.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }
}
