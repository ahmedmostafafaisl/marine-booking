<?php

namespace App\Http\Resources\ActivityFeature;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityFeatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->featureDefinition->key,
            'label' => $this->featureDefinition->label,
            'label_ar' => $this->featureDefinition->label_ar,
            'type' => $this->featureDefinition->type,
            'value' => $this->value,
            // Arabic text of a text-type feature (null for every other type).
            'value_ar' => $this->featureDefinition->type === 'text' ? $this->value_text_ar : null,
        ];
    }
}
