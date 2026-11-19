<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Site */
class SiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'name_display' => $this->translate('name'),
            'site_type' => $this->site_type,
            'city' => $this->city,
            'is_active' => $this->is_active,
        ];
    }
}
