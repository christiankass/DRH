<?php

use App\Modules\Core\Database\SqlFileMigration;

return new class extends SqlFileMigration
{
    protected function file(): string
    {
        return '04_temps_presences_edge.sql';
    }
};
