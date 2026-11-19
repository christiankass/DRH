<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'acronym' => $this->acronym,
            'name' => $this->name,
            'name_display' => $this->translate('name'),
            'organization_type' => $this->organization_type,
            'parent_organization_id' => $this->parent_organization_id,
            'default_locale' => $this->default_locale,
            'default_currency' => $this->default_currency,
            'timezone' => $this->timezone,
            'status' => $this->status,
        ];
    }
}
