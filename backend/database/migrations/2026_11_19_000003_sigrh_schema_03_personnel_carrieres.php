<?php

use App\Modules\Core\Database\SqlFileMigration;

return new class extends SqlFileMigration
{
    protected function file(): string
    {
        return '03_personnel_carrieres.sql';
    }
};
