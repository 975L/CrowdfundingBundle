<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

// Answers the rows it was given, everything this test reads having been assembled by the time the query is run
class ScalarQueryAnswering extends Query
{
    public function __construct(EntityManagerInterface $entityManager, private readonly array $rows)
    {
        parent::__construct($entityManager);
    }

    #[\Override]
    public function getScalarResult(): array
    {
        return $this->rows;
    }
}
