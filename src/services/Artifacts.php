<?php

namespace justinholtweb\awesemo\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\FileHelper;
use craft\helpers\StringHelper;
use justinholtweb\awesemo\Plugin;
use RuntimeException;
use yii\base\Component;

/**
 * Everything Awesemo writes to `storage/awesemo/`, kept in the database as well.
 *
 * The file is the fast path — a page view reads the runtime index from local disk and never
 * touches the database for it. The row is what survives the disk going away, which on Craft
 * Cloud and any other ephemeral or load-balanced host is every new container: without it, a
 * fresh container has no catalogue, the picker says to build one, shims stop resolving, and the
 * sprite route 404s, while the site that built it all is still happily configured.
 *
 * So a missing file is not "never built" until the database agrees. The first request on a new
 * container restores it from its row, stamped with the row's time so a `?v=` cache-buster or a
 * "built at" is the same on every server.
 */
class Artifacts extends Component
{
    public const TABLE = '{{%awesemo_artifacts}}';

    /** @var array<string, bool> Names already looked for in the database this request and not found. */
    private array $absent = [];

    public function getStoragePath(bool $create = true): string
    {
        $path = Craft::$app->getPath()->getStoragePath($create) . DIRECTORY_SEPARATOR . 'awesemo';

        if ($create && !is_dir($path)) {
            FileHelper::createDirectory($path);
        }

        return $path;
    }

    public function path(string $name): string
    {
        return $this->getStoragePath() . DIRECTORY_SEPARATOR . $name;
    }

    /**
     * The local file for an artifact, restored from the database when this server lacks it.
     *
     * @return string|null The path, or null when it exists nowhere.
     */
    public function local(string $name): ?string
    {
        $file = $this->path($name);

        if (is_file($file)) {
            return $file;
        }

        if (isset($this->absent[$name])) {
            return null;
        }

        $row = $this->row($name);

        if ($row === null) {
            $this->absent[$name] = true;

            return null;
        }

        try {
            $this->writeFile($file, (string)$row['data']);
        } catch (\Throwable $e) {
            Craft::warning('Could not restore ' . $name . ' to local storage: ' . $e->getMessage(), Plugin::LOG_CATEGORY);

            return null;
        }

        $time = strtotime((string)$row['dateUpdated'] . ' UTC');

        if ($time) {
            @touch($file, $time);
        }

        return $file;
    }

    public function exists(string $name): bool
    {
        return $this->local($name) !== null;
    }

    public function get(string $name): ?string
    {
        $file = $this->local($name);

        return $file !== null ? (string)file_get_contents($file) : null;
    }

    /** Write the file and its row. The file first, so this server is right even if the database is not. */
    public function put(string $name, string $contents): void
    {
        $file = $this->path($name);
        $this->writeFile($file, $contents);
        unset($this->absent[$name]);

        try {
            $now = Db::prepareDateForDb(new \DateTime());

            Db::upsert(self::TABLE, [
                'name' => $name,
                'data' => $contents,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => StringHelper::UUID(),
            ], [
                'data' => $contents,
                'dateUpdated' => $now,
            ]);
        } catch (\Throwable $e) {
            // The file is written and this server works; only the next container will not.
            Craft::warning('Could not persist ' . $name . ' to the database: ' . $e->getMessage(), Plugin::LOG_CATEGORY);
        }
    }

    public function delete(string $name): void
    {
        @unlink($this->path($name));
        $this->absent[$name] = true;

        try {
            Db::delete(self::TABLE, ['name' => $name]);
        } catch (\Throwable $e) {
            Craft::warning('Could not delete ' . $name . ' from the database: ' . $e->getMessage(), Plugin::LOG_CATEGORY);
        }
    }

    /** @return string[] Every artifact name starting with a prefix, on disk or in the database. */
    public function names(string $prefix): array
    {
        $names = [];

        foreach (glob($this->getStoragePath() . DIRECTORY_SEPARATOR . $prefix . '*') ?: [] as $file) {
            if (!str_ends_with($file, '.tmp')) {
                $names[basename($file)] = true;
            }
        }

        try {
            $rows = (new Query())
                ->select(['name'])
                ->from(self::TABLE)
                ->where(['like', 'name', $prefix . '%', false])
                ->column();

            foreach ($rows as $name) {
                $names[(string)$name] = true;
            }
        } catch (\Throwable) {
            // No table yet — a pending migration. Disk is all there is.
        }

        return array_keys($names);
    }

    public function forget(): void
    {
        $this->absent = [];
    }

    // -------------------------------------------------------------------------

    private function row(string $name): ?array
    {
        try {
            $row = (new Query())
                ->select(['data', 'dateUpdated'])
                ->from(self::TABLE)
                ->where(['name' => $name])
                ->one();
        } catch (\Throwable) {
            // The table does not exist until the plugin's migration has run. Until then this
            // behaves exactly as the file-only version did.
            return null;
        }

        return is_array($row) ? $row : null;
    }

    /**
     * Written beside and moved into place: a half-written catalogue read by a concurrent request
     * is a page of missing icons, and rename() is atomic where it matters.
     */
    private function writeFile(string $file, string $contents): void
    {
        $temp = $file . '.' . getmypid() . '.tmp';

        if (file_put_contents($temp, $contents) === false || !rename($temp, $file)) {
            @unlink($temp);

            throw new RuntimeException('Could not write ' . $file . '.');
        }
    }
}
