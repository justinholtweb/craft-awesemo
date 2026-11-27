<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use JustinHoltWeb\Awesemo\Database\Migrations\Install;

/**
 * Awesemo 5.0.1: the `awesemo_artifacts` table.
 *
 * Kept under its Craft 5 name so sites that ran it on Awesemo 5 see it as applied. On a fresh
 * install, Install has already created the table and this does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! class_exists(Install::class)) {
            require_once __DIR__.'/Install.php';
        }

        Install::createArtifactsTable();
    }

    public function down(): void {}
};
