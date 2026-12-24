<?php

namespace App\Sync;

use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** Test-Cloud: Ordner auf dem Server, je Person getrennt. Kennung = Inode, damit Umbenennen erkannt wird. */
final class FakeCloudStorage implements CloudStorage
{
    private readonly string $root;

    public function __construct(string $userId, string $targetPath)
    {
        $this->root = rtrim((string) config('sign.sync.fake_path'), '/').'/'.$userId.'/'.self::safe($targetPath);
        File::ensureDirectoryExists($this->root, 0700);
    }

    public function list(): array
    {
        clearstatcache();
        $items = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && ! $file->isLink()) {
                $items[] = $this->item($file->getPathname());
            }
        }

        return $items;
    }

    public function download(CloudItem $item, string $path): void
    {
        File::copy($this->full($item->path), $path);
    }

    public function createFolder(string $path): CloudItem
    {
        File::ensureDirectoryExists($this->full($path), 0700);

        return $this->item($this->full($path));
    }

    public function upload(string $path, string $file, ?CloudItem $previous): CloudItem
    {
        $target = $this->full($path);
        if ($previous === null ? is_file($target) : (! is_file($target) || $this->item($target)->etag !== $previous->etag)) {
            throw new CloudChanged('Die Datei in der Cloud wurde inzwischen geändert.');
        }
        File::copy($file, $target);

        return $this->item($target);
    }

    public function move(CloudItem $item, string $path): CloudItem
    {
        $target = $this->full($path);
        if (file_exists($target)) {
            throw new CloudChanged('Am Ziel liegt schon eine Datei.');
        }
        File::ensureDirectoryExists(dirname($target), 0700);
        rename($this->full($item->path), $target);

        return $this->item($target);
    }

    public function trash(CloudItem $item): void
    {
        $source = $this->full($item->path);
        $bin = dirname($this->root).'/.papierkorb';
        File::ensureDirectoryExists($bin, 0700);
        if (file_exists($source)) {
            rename($source, $bin.'/'.now()->format('YmdHis').'-'.bin2hex(random_bytes(3)).'-'.basename($source));
        }
    }

    private function item(string $full): CloudItem
    {
        clearstatcache(true, $full);
        $folder = is_dir($full);

        return new CloudItem(
            (string) fileinode($full), ltrim(substr($full, strlen($this->root)), '/'), $folder,
            $folder ? '' : (string) hash_file('sha256', $full), CarbonImmutable::createFromTimestampUTC((int) filemtime($full)),
        );
    }

    private function full(string $path): string
    {
        return $this->root.'/'.self::safe($path);
    }

    /** Nie aus dem Zielordner hinaus. */
    private static function safe(string $path): string
    {
        return implode('/', array_filter(explode('/', str_replace('\\', '/', $path)), fn (string $part): bool => ! in_array($part, ['', '.', '..'], true)));
    }
}
