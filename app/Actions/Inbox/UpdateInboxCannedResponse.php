<?php

declare(strict_types=1);

namespace App\Actions\SavedReply;

use App\Models\SavedReply;

class UpdateSavedReply
{
    /** @param array{name: string, content: string} $data */
    public static function execute(SavedReply $savedReply, array $data): SavedReply
    {
        $savedReply->update([
            'name' => data_get($data, 'name'),
            'content' => data_get($data, 'content'),
        ]);

        return $savedReply;
    }
}
