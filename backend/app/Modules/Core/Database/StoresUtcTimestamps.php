<?php

namespace App\Modules\Core\Database;

/**
 * Les horodatages reçus avec un fuseau (ex. 2026-11-02T08:20:00+01:00, heure de Kinshasa) sont
 * convertis en UTC avant l'écriture : le format de date d'Eloquent n'a pas de fuseau et la
 * session SQL est en UTC. Sans cela, une heure locale serait enregistrée comme une heure UTC.
 */
trait StoresUtcTimestamps
{
    public function fromDateTime($value)
    {
        return empty($value) ? $value : $this->asDateTime($value)->utc()->format($this->getDateFormat());
    }
}
