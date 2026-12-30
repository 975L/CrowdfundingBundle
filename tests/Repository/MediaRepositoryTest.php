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

// The single-table base the declared-files health check walks: a row naming no file has nothing to check against the disk, and reporting it would flood the dashboard
class MediaRepositoryTest extends TestCase
{
    public function testFindWithFilenameLeavesOutTheRowsNamingNoFile(): void
    {
        $repository = $this->createRepository();

        $repository->findWithFilename();

        $this->assertStringContainsString('m.name IS NOT NULL', $repository->dql);
        $this->assertStringContainsString('m.name != :empty', $repository->dql);
        $this->assertSame('', $repository->parameter('empty'));
    }

    // Read in the order the dashboard prints them, so the same run twice lists the same rows in the same place
    public function testFindWithFilenameOrdersOnTheFilename(): void
    {
        $repository = $this->createRepository();

        $repository->findWithFilename();

        $this->assertStringContainsString('ORDER BY m.name ASC', $repository->dql);
    }

    // Doctrine's own QueryBuilder on an EntityManager answering nothing: the DQL it assembled is read back at createQuery()
    private function createRepository(): MediaRepositoryDqlFixture
    {
        $repository = new MediaRepositoryDqlFixture();

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQuery')->willReturnCallback(static function (string $dql) use ($repository, $entityManager): Query {
            $repository->dql = $dql;

            return new MediaQueryAnsweringNothing($entityManager);
        });

        $repository->useEntityManager($entityManager);

        return $repository;
    }
}
