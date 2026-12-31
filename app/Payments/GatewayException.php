<?php

namespace App\Payments;

final class GatewayException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Sandbox gateway operation could not be confirmed.');
    }
}
