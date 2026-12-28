<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ProductImageReference implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The image reference must be a string.');
            return;
        }

        // Local uploads use generated filenames; optional HTTPS URLs are browser-only,
        // never fetched by the server. Reject data:, javascript:, protocol-relative and credentials.
        if (preg_match('~^/storage/products/[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)$~D', $value)) {
            return;
        }
        $url = parse_url($value);
        if (filter_var($value, FILTER_VALIDATE_URL) && ($url['scheme'] ?? null) === 'https'
            && ! isset($url['user'], $url['pass']) && ! isset($url['user']) && ! isset($url['pass'])) {
            return;
        }
        $fail('Use an uploaded product image or an HTTPS image URL.');
    }
}
