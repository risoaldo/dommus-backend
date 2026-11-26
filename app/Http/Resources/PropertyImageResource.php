<?php

namespace App\Http\Resources;

use App\Models\PropertyImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PropertyImage
 */
class PropertyImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'property_id' => $this->property_id,
            'url' => PropertyImage::publicUrl($this->path),
            'thumbnail_url' => PropertyImage::publicUrl($this->thumbnail_path),
            'is_primary' => $this->is_primary,
            'order' => $this->order,
        ];
    }
}
