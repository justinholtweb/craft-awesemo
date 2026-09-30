<?php

namespace justinholtweb\awesemo\migrations;

use craft\db\Migration;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use justinholtweb\awesemo\services\Artifacts;

/**
 * Keep a copy of `storage/awesemo/` in the database.
 *
 * On Craft Cloud, and on any host whose disk does not outlive the container, the catalogue built
 * yesterday is gone today and the picker asks for a rebuild (issue #1). Whatever is on this
 * server's disk now is copied in, so a site that already has a catalogue does not have to build
 * it again; a site that has nothing gets one built the first time a picker opens.
 */
class m260930_000000_artifacts extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Artifacts::TABLE)) {
            $this->createTable(Artifacts::TABLE, [
                'id' => $this->primaryKey(),
                'name' => $this->string(255)->notNull(),
                'data' => $this->longText()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, Artifacts::TABLE, ['name'], true);
        }

        $this->importFromStorage();

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Artifacts::TABLE);

        return true;
    }

    private function importFromStorage(): void
    {
        $dir = \Craft::$app->getPath()->getStoragePath(false) . DIRECTORY_SEPARATOR . 'awesemo';
        $patterns = ['runtime-*.json', 'catalog-*.json', 'paths-*.json', 'sprite-*.svg', 'usage.json'];

        foreach ($patterns as $pattern) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . $pattern) ?: [] as $file) {
                $contents = @file_get_contents($file);

                if ($contents === false || $contents === '') {
                    continue;
                }

                $date = Db::prepareDateForDb(new \DateTime('@' . (int)filemtime($file)));

                Db::upsert(Artifacts::TABLE, [
                    'name' => basename($file),
                    'data' => $contents,
                    'dateCreated' => $date,
                    'dateUpdated' => $date,
                    'uid' => StringHelper::UUID(),
                ], false, [], false, $this->db);
            }
        }
    }
}
