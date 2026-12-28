<?php

declare(strict_types=1);

namespace App\Actions\SavedReply;

use App\Models\SavedReply;

class DeleteSavedReply
{
    public static function execute(SavedReply $savedReply): void
    {
        $savedReply->delete();
    }
}
