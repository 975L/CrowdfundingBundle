<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\UiBundle\Contract\BlockCacheTagProviderInterface;
use c975L\UiBundle\Entity\Block;

// Only the slider is cached, carrying the campaign tag; the others are "cacheable: false"
class CrowdfundingBlockCacheTagProvider implements BlockCacheTagProviderInterface
{
    public function getCacheTagResolvers(): array
    {
        return [
            // The campaign's medias and nothing else: no date is read, no visitor named, so the tag is all this one needs
            'crowdfunding_slider' => static fn (Block $block): array => [CrowdfundingBlockCacheInvalidator::CACHE_TAG_CROWDFUNDING],
        ];
    }
}
