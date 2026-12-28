<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // return parent::toArray($request);
        return [
            "id" => $this->id,
            "first_name" => $this->first_name,
            "last_name" => $this->last_name,
            "email" => $this->email,
            "total" => $this->total,
            "total_minor" => $this->total_minor,
            "status" => $this->status->value,
            "currency" => $this->currency,
            "shipping_address" => $this->shipping_address,
            "orderItems" => OrderItemResource::collection($this->whenLoaded('orderItems')),
        ];
    }
}
