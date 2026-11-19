<?php

use App\Modules\Core\Database\SqlFileMigration;

return new class extends SqlFileMigration
{
    protected function file(): string
    {
        return '11_rls_droits.sql';
    }
};
