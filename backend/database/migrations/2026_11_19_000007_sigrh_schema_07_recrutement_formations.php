<?php

use App\Modules\Core\Database\SqlFileMigration;

return new class extends SqlFileMigration
{
    protected function file(): string
    {
        return '07_recrutement_formations.sql';
    }
};
