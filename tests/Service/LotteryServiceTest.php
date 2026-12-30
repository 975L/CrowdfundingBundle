<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Service;

use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingContributor;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryPrize;
use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Message\LotteryWinningTicketMessage;
use c975L\CrowdfundingBundle\Repository\LotteryTicketRepository;
use c975L\CrowdfundingBundle\Service\LotteryService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class LotteryServiceTest extends TestCase
{
    // "XX-9999-XXX", the letters taken from an alphabet without A, E, I, O or U so a number can be read out loud without ambiguity
    public function testGenerateTicketNumberFollowsTheReadableFormat(): void
    {
        $number = $this->createService()->generateTicketNumber();

        $this->assertMatchesRegularExpression('/^[BCDFGHJKLMNPQRSTVWXYZ]{2}-\d{4}-[BCDFGHJKLMNPQRSTVWXYZ]{3}$/', $number);
    }

    // The column is unique: a number already taken is drawn again rather than handed back to be refused at flush
    public function testGenerateTicketNumberDrawsAgainOnATakenNumber(): void
    {
        $repository = new LotteryTicketRepositoryFixture(refusals: 3);

        $this->createService(ticketRepository: $repository)->generateTicketNumber();

        $this->assertSame(4, $repository->lookups);
    }

    // Twenty draws and it gives up: the alternative is a request looping forever on a table whose numbers are all taken
    public function testGenerateTicketNumberGivesUpAfterTwentyAttempts(): void
    {
        $repository = new LotteryTicketRepositoryFixture(refusals: \PHP_INT_MAX);

        $this->createService(ticketRepository: $repository)->generateTicketNumber();

        $this->assertSame(20, $repository->lookups);
    }

    // One ticket per unit taken, times what the counterpart entitles to, and once for each lottery the campaign runs
    public function testGenerateTicketsForContributorPersistsOneTicketPerUnitAndPerLottery(): void
    {
        $contributor = $this->createContributor(lotteries: 2);
        $counterpart = new CrowdfundingCounterpart()->setLotteryTickets(3);

        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->createService(entityManager: $entityManager)->generateTicketsForContributor($contributor, $counterpart, 2);

        $this->assertCount(12, $persisted);
        $this->assertContainsOnlyInstancesOf(LotteryTicket::class, $persisted);
    }

    // A counterpart entitling to none is simply not a lottery counterpart
    public function testGenerateTicketsForContributorWritesNothingForACounterpartWithoutTickets(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $this->createService(entityManager: $entityManager)->generateTicketsForContributor(
            $this->createContributor(),
            new CrowdfundingCounterpart()->setLotteryTickets(0),
            2,
        );
    }

    // A lottery switched off, past its draw date or with a prize already drawn sells no more tickets
    public function testGenerateTicketsForContributorSkipsTheClosedLotteries(): void
    {
        $crowdfunding = new Crowdfunding();
        $crowdfunding->addLottery(new Lottery()->setIsActive(false));
        $crowdfunding->addLottery(new Lottery()->setDrawDate(new \DateTimeImmutable('-1 day')));
        $drawn = $this->createLottery([1]);
        $drawn->getPrizes()->first()->setWinningTicket($this->createTicket('AA-0001-BBB'));
        $crowdfunding->addLottery($drawn);
        $open = new Lottery()->setDrawDate(new \DateTimeImmutable('+1 month'));
        $crowdfunding->addLottery($open);

        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->createService(entityManager: $entityManager)->generateTicketsForContributor(new CrowdfundingContributor()->setCrowdfunding($crowdfunding), new CrowdfundingCounterpart()->setLotteryTickets(1), 1);

        $this->assertCount(1, $persisted);
        $this->assertSame($open, $persisted[0]->getLottery());
    }

    // Each ticket carries who took it, under which counterpart and for which lottery: that is what the winner's email is built from
    public function testGenerateTicketsForContributorTiesEachTicketToItsLotteryAndItsBuyer(): void
    {
        $contributor = $this->createContributor();
        $counterpart = new CrowdfundingCounterpart()->setLotteryTickets(1);

        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->createService(entityManager: $entityManager)->generateTicketsForContributor($contributor, $counterpart, 1);

        $ticket = $persisted[0];
        $this->assertSame($contributor, $ticket->getContributor());
        $this->assertSame($counterpart, $ticket->getCounterpart());
        $this->assertSame($contributor->getCrowdfunding()->getLotteries()[0], $ticket->getLottery());
        $this->assertInstanceOf(\DateTimeImmutable::class, $ticket->getCreation());
    }

    // The rank comes off the url, where nothing says the lottery has a prize of that rank: first() answers false on an empty collection, and reading the prize on it was a fatal error on the drawing endpoint
    public function testDrawWinnerAnswersNullForARankTheLotteryHasNoPrizeFor(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);

        $this->assertNull($this->createService()->drawWinner($lottery, 4));
    }

    public function testDrawWinnerAnswersNullWhenNoTicketWasSold(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);

        $this->assertNull($this->createService(ticketRepository: new LotteryTicketRepositoryFixture(tickets: []))->drawWinner($lottery, 1));
    }

    // A prize already drawn hands back its own winner: the endpoint is a POST an admin can send twice
    public function testDrawWinnerNeverRedrawsAPrizeAlreadyDrawn(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);
        $winner = $this->createTicket('AB-1234-CDE');
        $lottery->getPrizes()[0]->setWinningTicket($winner);

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->never())->method('dispatch');

        $this->assertSame($winner, $this->createService(messageBus: $messageBus)->drawWinner($lottery, 1));
    }

    // Another request drew the prize while this one waited for the lock: its winner is read back, never drawn over nor mailed again
    public function testDrawWinnerKeepsTheWinnerDrawnWhileItWaited(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);
        $winner = $this->createTicket('AB-1234-CDE');

        $locks = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $draw): mixed => $draw());
        $entityManager->method('refresh')->willReturnCallback(static function (object $entity, ?LockMode $lockMode = null) use (&$locks, $winner): void {
            $locks[] = [$entity::class, $lockMode];
            if ($entity instanceof LotteryPrize) {
                $entity->setWinningTicket($winner);
            }
        });
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->never())->method('dispatch');

        $drawn = $this->createService($entityManager, new LotteryTicketRepositoryFixture(tickets: [$this->createTicket('FG-5678-HJK')]), $messageBus)->drawWinner($lottery, 1);

        $this->assertSame($winner, $drawn);
        $this->assertSame([[Lottery::class, LockMode::PESSIMISTIC_WRITE], [LotteryPrize::class, LockMode::NONE]], $locks);
    }

    public function testDrawWinnerHoldsTheDrawnTicketOnThePrizeAndDatesIt(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);
        $ticket = $this->createTicket('AB-1234-CDE');

        $winner = $this->createService(ticketRepository: new LotteryTicketRepositoryFixture(tickets: [$ticket]))->drawWinner($lottery, 1);

        $this->assertSame($ticket, $winner);
        $this->assertSame($ticket, $lottery->getPrizes()[0]->getWinningTicket());
        $this->assertInstanceOf(\DateTimeImmutable::class, $lottery->getPrizes()[0]->getDrawDate());
    }

    // The winner is written before the email is asked for, and the message carries the prize the mail is built from
    public function testDrawWinnerAnnouncesTheWinnerOnce(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1]);

        $dispatched = [];
        $messageBus = $this->createStub(MessageBusInterface::class);
        $messageBus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;

            return new Envelope($message);
        });

        $this->createService(ticketRepository: new LotteryTicketRepositoryFixture(tickets: [$this->createTicket('AB-1234-CDE')]), messageBus: $messageBus)->drawWinner($lottery, 1);

        $this->assertCount(1, $dispatched);
        $this->assertInstanceOf(LotteryWinningTicketMessage::class, $dispatched[0]);
    }

    // One ticket never wins twice in the same lottery
    public function testDrawWinnerLeavesOutATicketThatAlreadyWonAnotherPrize(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1, 2]);
        $first = $this->createTicket('AB-1234-CDE');
        $second = $this->createTicket('FG-5678-HJK');
        $lottery->getPrizes()[0]->setWinningTicket($first);

        $winner = $this->createService(ticketRepository: new LotteryTicketRepositoryFixture(tickets: [$first, $second]))->drawWinner($lottery, 2);

        $this->assertSame($second, $winner);
    }

    // Every ticket having already won, there is nothing left to draw - which used to call itself again on the very same list, until the stack ran out
    public function testDrawWinnerAnswersNullWhenEveryTicketHasAlreadyWon(): void
    {
        $lottery = $this->createLottery(prizeRanks: [1, 2]);
        $ticket = $this->createTicket('AB-1234-CDE');
        $lottery->getPrizes()[0]->setWinningTicket($ticket);

        $this->assertNull($this->createService(ticketRepository: new LotteryTicketRepositoryFixture(tickets: [$ticket]))->drawWinner($lottery, 2));
    }

    private function createTicket(string $number): LotteryTicket
    {
        return new LotteryTicket()->setNumber($number);
    }

    // A prize being drawn has been through the database, and its id is what the winner's email is asked for - assigned here as Doctrine would, the setter having none.
    /** @param list<int> $prizeRanks */
    private function createLottery(array $prizeRanks = []): Lottery
    {
        $lottery = new Lottery();

        foreach ($prizeRanks as $rank) {
            $prize = new LotteryPrize()->setRank($rank)->setTitle('Lot ' . $rank);
            new \ReflectionProperty(LotteryPrize::class, 'id')->setValue($prize, $rank);
            $lottery->addPrize($prize);
        }

        return $lottery;
    }

    private function createContributor(int $lotteries = 1): CrowdfundingContributor
    {
        $crowdfunding = new Crowdfunding();
        for ($i = 0; $i < $lotteries; ++$i) {
            $crowdfunding->addLottery(new Lottery());
        }

        return new CrowdfundingContributor()->setCrowdfunding($crowdfunding);
    }

    private function createService(
        ?EntityManagerInterface $entityManager = null,
        ?LotteryTicketRepository $ticketRepository = null,
        ?MessageBusInterface $messageBus = null,
    ): LotteryService {
        if (null === $messageBus) {
            $messageBus = $this->createStub(MessageBusInterface::class);
            $messageBus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        }

        if (null === $entityManager) {
            $entityManager = $this->createStub(EntityManagerInterface::class);
            $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $draw): mixed => $draw());
        }

        return new LotteryService(
            $entityManager,
            $ticketRepository ?? new LotteryTicketRepositoryFixture(),
            $messageBus,
        );
    }
}
