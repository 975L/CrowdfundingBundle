<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Service;

use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Repository\LotteryTicketRepository;

// findOneBy() and findBy() are overridden without the parent constructor, as GalleryBundle does, lacking an EntityManager
class LotteryTicketRepositoryFixture extends LotteryTicketRepository
{
    public int $lookups = 0;

    /** @param list<LotteryTicket> $tickets */
    public function __construct(
        private readonly array $tickets = [],
        private readonly int $refusals = 0,
    ) {
    }

    // Answers "this number is taken" for the first $refusals lookups, so the retry loop is exercised without a database
    #[\Override]
    public function findOneBy(array $criteria, ?array $orderBy = null): ?object
    {
        ++$this->lookups;

        return $this->lookups <= $this->refusals ? new LotteryTicket() : null;
    }

    /** @return list<LotteryTicket> */
    #[\Override]
    public function findBy(array $criteria, ?array $orderBy = null, ?int $limit = null, ?int $offset = null): array
    {
        return $this->tickets;
    }
}
