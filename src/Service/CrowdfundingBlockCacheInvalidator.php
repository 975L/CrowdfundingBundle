<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use Symfony\Contracts\Cache\TagAwareCacheInterface;

// Shared cache tag of this bundle's blocks, dropped here since BlockCacheInvalidationListener knows nothing of campaigns
class CrowdfundingBlockCacheInvalidator
{
    // Carried by "crowdfunding_slider", the one kind of this bundle whose render is cached: it draws the campaign's medias, which is all this tag has to be dropped on
    public const string CACHE_TAG_CROWDFUNDING = 'crowdfunding_campaign';

    public function __construct(private readonly TagAwareCacheInterface $cache)
    {
    }

    public function invalidateCrowdfunding(): void
    {
        $this->cache->invalidateTags([self::CACHE_TAG_CROWDFUNDING]);
    }
}
