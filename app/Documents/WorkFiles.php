<?php

namespace App\Documents;

use Illuminate\Support\Facades\File;
use RuntimeException;

/** Arbeitsordner für unverschlüsselte Zwischenstände; wird nach jedem Vorgang gelöscht, auch nach einem Fehler. */
final class WorkFiles
{
    private function __construct(private readonly string $directory) {}

    /**
     * @template T
     *
     * @param  callable(self): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        $directory = sys_get_temp_dir().'/eduksx-sign-'.bin2hex(random_bytes(8));
        if (! mkdir($directory, 0700, true)) {
            throw new RuntimeException('Arbeitsordner nicht anlegbar.');
        }
        try {
            return $callback(new self($directory));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function path(string $name): string
    {
        return $this->directory.'/'.$name;
    }

    public function write(string $name, string $bytes): string
    {
        $path = $this->path($name);
        if (file_put_contents($path, $bytes) === false) {
            throw new RuntimeException('Arbeitsdatei nicht beschreibbar.');
        }

        return $path;
    }
}
