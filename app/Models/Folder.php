<?php

namespace App\Models;

use App\Enums;

/**
 * Ordner der persönlichen Ablage.
 *
 * @property string $user_id
 * @property string|null $parent_id
 * @property string $name
 * @property Enums\SystemFolder|null $system_folder
 */
class Folder extends SignModel
{
    protected $table = 'folders';

    protected function casts(): array
    {
        return [
            'system_folder' => Enums\SystemFolder::class,
        ];
    }
}
