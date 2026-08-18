<?php

namespace justinholtweb\awesemo\records;

use craft\db\ActiveRecord;

/**
 * @property int $id
 * @property string $name
 * @property string $label
 * @property string|null $keywords
 * @property int $width
 * @property int $height
 * @property string $body
 */
class CustomIconRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%awesemo_customicons}}';
    }
}
