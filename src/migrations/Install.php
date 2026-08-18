<?php

namespace justinholtweb\awesemo\migrations;

use craft\db\Migration;

/**
 * One table, for the site's own uploaded icons.
 *
 * Everything else Awesemo knows — the catalogue, the paths, the subset, the sprite, the usage
 * scan — is derived data that can be rebuilt from the source, so it lives in `storage/` where a
 * deploy can throw it away without losing anything.
 */
class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists('{{%awesemo_customicons}}')) {
            $this->createTable('{{%awesemo_customicons}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string(128)->notNull(),
                'label' => $this->string(255)->notNull()->defaultValue(''),
                'keywords' => $this->text(),
                'width' => $this->integer()->notNull()->defaultValue(512),
                'height' => $this->integer()->notNull()->defaultValue(512),
                'body' => $this->mediumText()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            // A name is how an icon is referenced, so two icons cannot share one.
            $this->createIndex(null, '{{%awesemo_customicons}}', ['name'], true);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%awesemo_customicons}}');

        return true;
    }
}
