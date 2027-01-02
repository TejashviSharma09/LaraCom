<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // return parent::toArray($request);
        $locale = $request->routeIs('api.v1.catalog.staff', 'api.v1.catalog.staff.detail', 'api.v1.products.store', 'api.v1.products.update') ? null : $request->query('locale', app()->getLocale());
        $translation = $this->relationLoaded('translations') && is_string($locale) && in_array($locale, ['en','hi','fr'], true)
            ? $this->translations->firstWhere('locale', $locale) : null;
        return [
            "id" => $this->id,
            "title" => $translation?->name ?? $this->title,
            "description" => $translation?->description ?? $this->description,
            "image" => $this->image,
            "price" => $this->price,
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => [
                'id'=>$v->id, 'sku'=>$v->sku, 'price_minor'=>$v->price_minor, 'currency'=>$v->currency,
                'active'=>(bool) $v->active, 'option_ids'=>$v->options->pluck('id')->all(),
                'availability'=>$v->inventory === null ? 'unknown' : ($v->inventory->available() > 0 ? 'in_stock' : 'out_of_stock'),
            ])),
            'media' => $this->whenLoaded('media', fn () => $this->media->map(fn ($m)=>['id'=>$m->id,'url'=>'/storage/'.$m->path,'position'=>$m->position])),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand?->only(['id', 'name', 'slug'])),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map->only(['id', 'name', 'slug'])),
            'status' => $this->when($request->routeIs('api.v1.catalog.staff', 'api.v1.catalog.staff.detail', 'api.v1.catalog.transition', 'api.v1.products.store', 'api.v1.products.update'), fn () => $this->status?->value ?? 'legacy'),
            'published_at' => $this->when($request->routeIs('api.v1.catalog.staff'), fn () => $this->published_at),
        ];
    }
}
