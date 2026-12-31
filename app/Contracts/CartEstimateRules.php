<?php
namespace App\Contracts;
interface CartEstimateRules
{
    /** @return array{shipping_minor:int,tax_basis_points:int,version:string,tax_status:string} */
    public function forMethod(string $method): array;
}
