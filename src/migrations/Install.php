<?php

namespace justinholtweb\awesemo\migrations;

use craft\db\Migration;

/**
 * Two tables: the site's own uploaded icons, and a durable copy of what Awesemo writes to
 * `storage/`.
 *
 * The catalogue, the paths, the sprite and the usage scan are derived data that could be rebuilt
 * from the source — but on an ephemeral host `storage/` is thrown away with every container, and
 * rebuilding on every cold start is not an answer. See {@see \justinholtweb\awesemo\services\Artifacts}.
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

        if (!$this->db->tableExists('{{%awesemo_artifacts}}')) {
            $this->createTable('{{%awesemo_artifacts}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string(255)->notNull(),
                'data' => $this->longText()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, '{{%awesemo_artifacts}}', ['name'], true);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%awesemo_artifacts}}');
        $this->dropTableIfExists('{{%awesemo_customicons}}');

        return true;
    }
}
