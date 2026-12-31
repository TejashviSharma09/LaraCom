<?php
namespace App\Services;
use App\Contracts\CartEstimateRules;
use Illuminate\Validation\ValidationException;

final class ConfiguredCartEstimateRules implements CartEstimateRules
{
    public function forMethod(string $method): array
    {
        if (config('checkout.phase2_test_rules') && app()->environment(['local','testing'])) {
            if (!in_array($method,['pickup','test_shipping'],true)) { throw ValidationException::withMessages(['shipping_method'=>'Unknown test method.']); }
            return ['shipping_minor'=>$method==='pickup'?0:500,'tax_basis_points'=>500,'version'=>'test-v1','tax_status'=>'synthetic_test_only'];
        }
        if ($method!=='pickup') { throw ValidationException::withMessages(['shipping_method'=>'Shipping rules not configured.']); }
        return ['shipping_minor'=>0,'tax_basis_points'=>0,'version'=>'unconfigured-v1','tax_status'=>'not_configured'];
    }
}
