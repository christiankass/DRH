<?php

use App\Modules\Core\Database\SqlFileMigration;

return new class extends SqlFileMigration
{
    protected function file(): string
    {
        return '08_evaluations_missions_discipline_departs.sql';
    }
};
