<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\ConfigBundle\Service\SiteLocales;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\Lottery;

// The one place gating which languages each screen is translated in (LocalizedRouteNegotiator)
class CrowdfundingTranslatedLocales
{
    public function __construct(private readonly SiteLocales $siteLocales)
    {
    }

    // The index says the same thing in every language the site declares, everything on it but the campaigns' titles being this bundle's own interface
    /** @return list<string> */
    public function forIndex(): array
    {
        return $this->siteLocales->all();
    }

    // Campaign pages answer every declared language; translatedLocales() is what "hreflang" may name
    /** @return list<string> */
    public function forCrowdfunding(Crowdfunding $crowdfunding): array
    {
        return $this->siteLocales->all();
    }

    // A draw answers wherever its campaign does
    /** @return list<string> */
    public function forLottery(Lottery $lottery): array
    {
        return $this->siteLocales->all();
    }
}
