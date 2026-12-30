<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Repository;

use c975L\CrowdfundingBundle\Entity\CrowdfundingNews;
use c975L\CrowdfundingBundle\Repository\CrowdfundingNewsRepository;

// The repository under test, its query builder recorded by the shared trait
class CrowdfundingNewsRepositoryDqlFixture extends CrowdfundingNewsRepository
{
    use DqlFixtureTrait;

    protected function entityClass(): string
    {
        return CrowdfundingNews::class;
    }
}
