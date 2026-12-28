<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Google = 'google';
    case Github = 'github';
    case Facebook = 'facebook';
    case LinkedIn = 'linkedin-openid';
}
