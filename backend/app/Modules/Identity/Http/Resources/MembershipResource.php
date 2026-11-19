<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Core\I18n\I18nText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Institution accessible au compte (ligne de app_current_user_memberships()). */
class MembershipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->organization_id,
            'code' => $this->code,
            'acronym' => $this->acronym,
            'name' => $this->name,
            'name_display' => I18nText::resolve($this->name),
            'is_default' => (bool) $this->is_default,
        ];
    }
}
