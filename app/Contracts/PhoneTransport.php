<?php
namespace App\Contracts;
interface PhoneTransport {
    public function otp(string $recipient,string $code): string;
    public function whatsapp(string $recipient,string $template,array $variables): string;
}
