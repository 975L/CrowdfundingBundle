<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryPrize;
use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Repository\LotteryTicketRepository;
use c975L\CrowdfundingBundle\Service\LotteryService;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

// The draw run through the real ORM, a stubbed EntityManager proving nothing of what a refresh reads again
#[RequiresPhpExtension('pdo_sqlite')]
class LotteryDrawOnADatabaseTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2) . '/src/Entity'], true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER, true));
        $config->enableNativeLazyObjects(true);

        // The user is the site's own entity: any mapped class stands for it, the draw never reading one
        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(UserInterface::class, Lottery::class, []);
        $eventManager = new EventManager();
        $eventManager->addEventSubscriber($resolver);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config, $eventManager);
        $connection = $this->entityManager->getConnection();

        // Columns read from the mapping, the draw needing no other table
        foreach ([Lottery::class, LotteryPrize::class, LotteryTicket::class] as $class) {
            $metadata = $this->entityManager->getClassMetadata($class);
            $columns = $metadata->getColumnNames();
            foreach ($metadata->getAssociationNames() as $association) {
                if ($metadata->isSingleValuedAssociation($association)) {
                    $columns[] = $metadata->getSingleAssociationJoinColumnName($association);
                }
            }
            $connection->executeStatement(\sprintf('CREATE TABLE %s (%s)', $metadata->getTableName(), implode(' NUMERIC, ', $columns) . ' NUMERIC'));
        }

        $connection->insert('crowdfunding_lottery', ['id' => 1, 'identifier' => 'item-1', 'is_active' => 1, 'creation' => '2026-01-01 00:00:00']);
        $connection->insert('crowdfunding_lottery_prize', ['id' => 1, 'lottery_id' => 1, 'title' => 'item-1', 'description' => 'item-1', 'rank' => 1, 'creation' => '2026-01-01 00:00:00']);
        foreach ([1, 2] as $id) {
            $connection->insert('crowdfunding_lottery_ticket', ['id' => $id, 'lottery_id' => 1, 'contributor_id' => 1, 'counterpart_id' => 1, 'number' => 'AB-000' . $id . '-CDE', 'creation' => '2026-01-01 00:00:00']);
        }
    }

    public function testTheDrawIsWrittenAndItsWinnerToldOnce(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->once())->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $service = $this->service($messageBus);
        $lottery = $this->lottery();

        $winner = $service->drawWinner($lottery, 1);

        $this->assertNotNull($winner);
        $this->assertSame($winner, $service->drawWinner($lottery, 1));
        $this->assertSame($winner->getId(), (int) $this->entityManager->getConnection()->fetchOne('SELECT winning_ticket_id FROM crowdfunding_lottery_prize'));
    }

    // Another request drew after this one had loaded the prizes: its winner stands
    public function testAWinnerWrittenMeanwhileIsReadAgain(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->never())->method('dispatch');
        $lottery = $this->lottery();
        $this->assertNull($lottery->getPrizes()->first()->getWinningTicket());
        $this->entityManager->getConnection()->update('crowdfunding_lottery_prize', ['winning_ticket_id' => 2], ['id' => 1]);

        $this->assertSame(2, $this->service($messageBus)->drawWinner($lottery, 1)?->getId());
    }

    private function lottery(): Lottery
    {
        return $this->entityManager->find(Lottery::class, 1) ?? throw new \LogicException('The lottery is missing.');
    }

    private function service(MessageBusInterface $messageBus): LotteryService
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new LotteryService($this->entityManager, new LotteryTicketRepository($registry), $messageBus);
    }
}
