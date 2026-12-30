<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Repository;

use Doctrine\ORM\Query;

// Every terminal call answers an empty result: everything this test reads has already been assembled by the time the query is run
class QueryAnsweringNothing extends Query
{
    #[\Override]
    public function getResult($hydrationMode = self::HYDRATE_OBJECT): array
    {
        return [];
    }

    #[\Override]
    public function getSingleColumnResult(): array
    {
        return [];
    }

    #[\Override]
    public function getOneOrNullResult($hydrationMode = null): mixed
    {
        return null;
    }
}
