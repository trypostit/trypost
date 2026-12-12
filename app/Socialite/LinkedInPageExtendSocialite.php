<?php

declare(strict_types=1);

namespace App\Socialite;

use SocialiteProviders\LinkedIn\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class LinkedInPageExtendSocialite
{
    public function handle(SocialiteWasCalled $socialiteWasCalled): void
    {
        $socialiteWasCalled->extendSocialite('linkedin-openid', Provider::class);
        $socialiteWasCalled->extendSocialite('linkedin-page', LinkedInPageProvider::class);
    }
}
