<?php

declare(strict_types=1);

namespace App\Actions\SavedReply;

use App\Models\SavedReply;
use App\Models\Workspace;

class CreateSavedReply
{
    /** @param array{name: string, content: string} $data */
    public static function execute(Workspace $workspace, array $data): SavedReply
    {
        return $workspace->savedReplies()->create([
            'name' => data_get($data, 'name'),
            'content' => data_get($data, 'content'),
        ]);
    }
}
