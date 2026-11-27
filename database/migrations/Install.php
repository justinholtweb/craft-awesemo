<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Database\Migrations;

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use JustinHoltWeb\Awesemo\Database\Tables;
use JustinHoltWeb\Awesemo\Services\Artifacts;

/**
 * Two tables: the site's own uploaded icons, and a durable copy of what Awesemo writes to
 * `storage/awesemo/`.
 *
 * The catalogue, the paths, the sprite and the usage scan are derived data that could be rebuilt
 * from the source — but on an ephemeral host `storage/` is thrown away with every container, and
 * rebuilding on every cold start is not an answer. See {@see Artifacts}.
 *
 * Sites upgrading from Awesemo 5.2 already have both, so each is only created when missing.
 */
class Install extends Migration
{
    public function up(): void
    {
        self::createCustomIconsTable();
        self::createArtifactsTable();
    }

    public static function createCustomIconsTable(): void
    {
        if (Schema::hasTable(Tables::CUSTOM_ICONS)) {
            return;
        }

        Schema::create(Tables::CUSTOM_ICONS, function (Blueprint $t): void {
            $t->integer('id', true);
            $t->string('name', 128);
            $t->string('label', 255)->default('');
            $t->text('keywords')->nullable();
            $t->integer('width')->default(512);
            $t->integer('height')->default(512);
            $t->mediumText('body');
            self::audit($t);
            // A name is how an icon is referenced, so two icons cannot share one.
            $t->unique(['name'], 'idx_awesemo_customicons_name');
        });
    }

    public static function createArtifactsTable(): void
    {
        if (Schema::hasTable(Tables::ARTIFACTS)) {
            return;
        }

        Schema::create(Tables::ARTIFACTS, function (Blueprint $t): void {
            $t->integer('id', true);
            $t->string('name', 255);
            $t->longText('data');
            self::audit($t);
            $t->unique(['name'], 'idx_awesemo_artifacts_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::ARTIFACTS);
        Schema::dropIfExists(Tables::CUSTOM_ICONS);
    }

    private static function audit(Blueprint $t): void
    {
        $t->dateTime('dateCreated');
        $t->dateTime('dateUpdated');
        $t->char('uid', 36)->default('0');
    }
}
