<?php

namespace App\Payments\Gateways;

use App\Payments\GatewayException;
use App\Payments\SandboxGuard;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class HttpGateway
{
    abstract protected function name(): string;

    protected function setting(string $name): string
    {
        SandboxGuard::requireEnabled();
        $value = config('payments.'.$this->name().'.'.$name);
        if (! is_string($value) || trim($value) === '') {
            throw new GatewayException;
        }
        return $value;
    }

    public function account(): string
    {
        $account = $this->setting('account');
        if (!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/D', $account)) { throw new GatewayException; }
        return $account;
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }

    protected function json(\Illuminate\Http\Client\Response $response): array
    {
        if (!$response->successful() || !is_array($data = $response->json())) {
            throw new GatewayException;
        }
        return $data;
    }

    protected function id(mixed $id): string
    {
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,160}$/D', $id)) {
            throw new GatewayException;
        }
        return $id;
    }

    protected function minor(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D', $value, $m)) { throw new GatewayException; }
        return (int)$m[1]*100+(int)$m[2];
    }
}
