<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Entity;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpartMedia;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

// The image of a counterpart: a lazy collection on its side, so a hydrated media costs no query for its counterpart, and still one counterpart at most, held by the unique column
class CrowdfundingCounterpartMediaMappingTest extends TestCase
{
    // The media's side is a collection, which Doctrine leaves unread until asked for, where an inverse one-to-one is fetched for every media
    public function testTheCounterpartIsReadOnlyWhenAskedFor(): void
    {
        $mapping = $this->entityManager()->getClassMetadata(CrowdfundingCounterpartMedia::class)->getAssociationMapping('crowdfundingCounterparts');

        $this->assertSame(ClassMetadata::ONE_TO_MANY, $mapping->type());
        $this->assertSame(ClassMetadata::FETCH_LAZY, $mapping->fetch);
    }

    // The column keeps its unique index: a media still belongs to one counterpart only, and the schema is the same as before
    public function testTheMediaColumnStaysUnique(): void
    {
        $entityManager = $this->entityManager();
        $metadata = $entityManager->getClassMetadata(CrowdfundingCounterpart::class);
        $table = new SchemaTool($entityManager)->getSchemaFromMetadata([$metadata])->getTable($metadata->getTableName());

        $unique = array_filter($table->getIndexes(), static fn (Index $index): bool => IndexType::UNIQUE === $index->getType()
            && ['media_id'] === array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns()));

        $this->assertCount(1, $unique);
    }

    // The media walks back to its counterpart for its path, and lets it go when cleared
    public function testTheMediaHoldsOneCounterpart(): void
    {
        $counterpart = new CrowdfundingCounterpart();
        $media = new CrowdfundingCounterpartMedia()->setCrowdfundingCounterpart($counterpart);

        $this->assertSame($counterpart, $media->getCrowdfundingCounterpart());

        $media->setCrowdfundingCounterpart(null);
        $this->assertNull($media->getCrowdfundingCounterpart());
    }

    // The bundle's mapping read on its own, its columns named as the sites name them
    private function entityManager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2) . '/src/Entity'], true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER));
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        // The site's user is the application's own entity: any mapped one stands in for it, the schema of the counterpart never reading it
        $eventManager = new EventManager();
        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(UserInterface::class, CrowdfundingCounterpart::class, []);
        $eventManager->addEventSubscriber($resolver);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config, $eventManager);
    }
}
