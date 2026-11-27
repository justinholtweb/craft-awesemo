<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Helpers\LegacyClassMap;

/**
 * Brings an Awesemo 5 install onto Awesemo 6.
 *
 * The field types moved from `justinholtweb\awesemo\fields\Icon(s)Field` to
 * `JustinHoltWeb\Awesemo\Fields\Icon(s)Field`. Craft stores the class in `fields.type` and project
 * config, so both are rewritten. Field values are JSON with no class names in them, and the
 * artifacts table is unchanged — the catalogue keys do not depend on the Craft version.
 *
 * Only changes what still needs changing, so a second run does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $renamed = 0;

        foreach (LegacyClassMap::MAP as $old => $new) {
            $renamed += DB::table(Table::FIELDS)->where('type', $old)->update(['type' => $new]);
        }

        $projectConfig = app(ProjectConfig::class);
        $muteEvents = $projectConfig->muteEvents;
        $projectConfig->muteEvents = true;

        try {
            foreach ((array) $projectConfig->get('fields') as $uid => $config) {
                $updated = LegacyClassMap::replace($config);

                if ($updated !== $config) {
                    $projectConfig->set("fields.$uid", $updated, 'Rename the Awesemo field types for Craft 6');
                    $renamed++;
                }
            }

            $projectConfig->saveModifiedConfigData();
        } finally {
            $projectConfig->muteEvents = $muteEvents;
        }

        if ($renamed > 0) {
            Log::info("[awesemo] Renamed the Awesemo 5 field types in $renamed places.");
        }
    }

    public function down(): void {}
};
