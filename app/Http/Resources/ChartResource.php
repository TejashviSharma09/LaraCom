<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_date' => $this->order_date,
            'order_gross_revenue' => ((int) $this->gross_minor) / 100,
            'gross_minor' => (int) $this->gross_minor,
            'currency' => config('checkout.currency'),
        ];
    }
}
