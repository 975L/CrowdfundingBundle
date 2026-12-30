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
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

// The three methods are tested for their joins, as a dropped one causes a query per collection and campaign
class CrowdfundingRepositoryTest extends TestCase
{
    // The index draws every campaign with its cover, in the order the admin arranged
    public function testFindAllSortedFetchesTheMediasAndOrdersOnThePosition(): void
    {
        $repository = $this->createRepository();

        $repository->findAllSorted();

        $this->assertStringContainsString('LEFT JOIN c.medias cm', $repository->dql);
        $this->assertStringContainsString('ORDER BY c.position ASC', $repository->dql);
    }

    // A hidden campaign is not opened yet and a trashed one is on its way out: neither belongs to the listing the index, the sitemap and the linkable routes are all drawn from
    public function testFindAllSortedLeavesOutTheHiddenAndTheTrashed(): void
    {
        $repository = $this->createRepository();

        $repository->findAllSorted();

        $this->assertStringContainsString('c.hidden = false', $repository->dql);
        $this->assertStringContainsString('c.isDeleted = false', $repository->dql);
    }

    // One collection fetched with the campaign: joining the five of them multiplied their rows by each other, a million of them for a campaign that works
    public function testFindOneBySlugFetchesTheCounterpartsOnly(): void
    {
        $repository = $this->createRepository();

        $repository->findOneBySlug('catalog');

        $this->assertStringContainsString('SELECT c, cc, ccm', $repository->dql);
        $this->assertStringContainsString('LEFT JOIN c.counterparts cc', $repository->dql);
        $this->assertStringContainsString('LEFT JOIN cc.media ccm', $repository->dql);
        foreach (['c.medias', 'c.videos', 'c.news', 'c.contributors', 'c.lotteries'] as $join) {
            $this->assertStringNotContainsString($join, $repository->dql);
        }

        $this->assertStringContainsString('WHERE c.slug = :slug', $repository->dql);
        $this->assertSame('catalog', $repository->parameter('slug'));
    }

    // The back office reaches a campaign by its id, and draws the same page
    public function testFindOneByIdLooksUpTheIdentifier(): void
    {
        $repository = $this->createRepository();

        $repository->findOneById(7);

        $this->assertStringContainsString('WHERE c.id = :id', $repository->dql);
        $this->assertSame(7, $repository->parameter('id'));
    }

    // A slug nobody carries answers null rather than throwing, the route resolving the campaign from the url
    public function testFindOneBySlugAnswersNullForAnUnknownSlug(): void
    {
        $this->assertNull($this->createRepository()->findOneBySlug('inconnu'));
    }

    // The front-end "Edit this block" button asks for every block of a page at once: one query filtered on the blocks, the campaign alone selected so its blocks collection is never left half-filled
    public function testFindByBlockIdsJoinsTheBlocksAndFiltersOnThem(): void
    {
        $repository = $this->createRepository();

        $repository->findByBlockIds([12, 13]);

        $this->assertStringContainsString('SELECT DISTINCT c FROM', $repository->dql);
        $this->assertStringContainsString('INNER JOIN c.blocks b', $repository->dql);
        $this->assertStringContainsString('WHERE b.id IN (:blockIds)', $repository->dql);
        $this->assertSame([12, 13], $repository->parameter('blockIds'));
    }

    // A page whose blocks were all just created carries no id to look up, and the query is never assembled
    public function testFindByBlockIdsQueriesNothingForAnEmptyList(): void
    {
        $repository = $this->createRepository();

        $this->assertSame([], $repository->findByBlockIds([]));
        $this->assertSame('', $repository->dql);
    }

    // What a post's campaign is chosen among: the visible ones open today, not posted yet, in the order the site lists them
    public function testFindRunningSortedKeepsTheOpenCampaignsNotPostedYet(): void
    {
        $repository = $this->createRepository();

        $repository->findRunningSorted(['7'], 48);

        foreach (['c.hidden = false', 'c.isDeleted = false', 'c.beginDate <= :today', 'c.endDate >= :today', 'c.id NOT IN (:excluded)', 'ORDER BY c.position ASC, c.id ASC'] as $part) {
            $this->assertStringContainsString($part, $repository->dql);
        }

        $this->assertSame([7], $repository->parameter('excluded'));
    }

    // Doctrine's own QueryBuilder, assembling the real DQL on an EntityManager that answers nothing: getQuery() hands the string it built to createQuery(), which is where it is read back
    private function createRepository(): CrowdfundingRepositoryDqlFixture
    {
        $repository = new CrowdfundingRepositoryDqlFixture();

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQuery')->willReturnCallback(static function (string $dql) use ($repository, $entityManager): Query {
            $repository->dql = $dql;

            return new QueryAnsweringNothing($entityManager);
        });

        $repository->useEntityManager($entityManager);

        return $repository;
    }
}
