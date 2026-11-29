<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChartResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // "order_date" => $this["Order Date"], 
            "order_date" => $this->{"Order Date"}, 
            "order_gross_revenue" => (float) $this->{"Order Gross Revenue"}, 
        ];
    }
}
