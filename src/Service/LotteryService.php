<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\CrowdfundingBundle\Entity\CrowdfundingContributor;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Message\LotteryWinningTicketMessage;
use c975L\CrowdfundingBundle\Repository\LotteryTicketRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\String\ByteString;

class LotteryService implements LotteryServiceInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LotteryTicketRepository $ticketRepository,
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    // Generates tickets for a contributor based on their purchase, in the lotteries still open only
    public function generateTicketsForContributor(CrowdfundingContributor $contributor, CrowdfundingCounterpart $counterpart, int $quantity): void
    {
        $ticketsToGenerate = (int) $counterpart->getLotteryTickets() * $quantity;
        if ($ticketsToGenerate <= 0) {
            return;
        }

        foreach ($contributor->getCrowdfunding()?->getLotteries() ?? [] as $lottery) {
            if (!$this->isOpen($lottery)) {
                continue;
            }

            for ($i = 0; $i < $ticketsToGenerate; ++$i) {
                $ticket = new LotteryTicket();
                $ticket->setLottery($lottery);
                $ticket->setContributor($contributor);
                $ticket->setCounterpart($counterpart);
                $ticket->setNumber($this->generateTicketNumber());
                $ticket->setCreation(new \DateTimeImmutable());

                $this->entityManager->persist($ticket);
            }
        }

        $this->entityManager->flush();
    }

    // A lottery switched off, past its draw date or with a prize already drawn takes no more tickets
    private function isOpen(Lottery $lottery): bool
    {
        if (!$lottery->isActive() || (null !== $lottery->getDrawDate() && $lottery->getDrawDate() <= new \DateTimeImmutable())) {
            return false;
        }

        foreach ($lottery->getPrizes() as $prize) {
            if (null !== $prize->getWinningTicket()) {
                return false;
            }
        }

        return true;
    }

    // Generates a unique ticket number - Format: XX-YYYY-ZZZ (2 letters, 4 numbers, 3 letters)
    public function generateTicketNumber(): string
    {
        $attempts = 0;
        $maxAttempts = 20;

        do {
            // Generate random parts
            $part1 = strtoupper(ByteString::fromRandom(2, 'BCDFGHJKLMNPQRSTVWXYZ')->toString());
            $part2 = sprintf('%04d', random_int(1, 9999));
            $part3 = strtoupper(ByteString::fromRandom(3, 'BCDFGHJKLMNPQRSTVWXYZ')->toString());

            $number = $part1 . '-' . $part2 . '-' . $part3;

            // Check if ticket number already exists
            $exists = $this->ticketRepository->findOneBy(['number' => $number]);

            ++$attempts;
        } while ($exists && $attempts < $maxAttempts);

        return $number;
    }

    // Draws a random winner for a prize
    public function drawWinner(Lottery $lottery, $prizeRank): ?LotteryTicket
    {
        // Finds the prize
        $prize = $lottery->getPrizes()
            ->filter(fn ($p) => $p->getRank() === $prizeRank)
            ->first()
        ;

        // The lottery holds no prize of that rank: first() answers false on an empty collection, and everything below reads the prize
        if (false === $prize) {
            return null;
        }

        // One draw at a time per lottery, the prizes read again once it is ours: two requests at once would each name a winner, and mail both
        $drawn = false;
        $winningTicket = $this->entityManager->wrapInTransaction(function () use ($lottery, $prize, &$drawn): ?LotteryTicket {
            $this->entityManager->refresh($lottery, LockMode::PESSIMISTIC_WRITE);
            foreach ($lottery->getPrizes() as $lotteryPrize) {
                $this->entityManager->refresh($lotteryPrize);
            }

            // Already drawn: the winner is the one the prize holds, a second call never redraws it
            if (null !== $prize->getWinningTicket()) {
                return $prize->getWinningTicket();
            }

            $ticket = $this->pickTicket($lottery);
            if (null === $ticket) {
                return null;
            }

            $prize->setWinningTicket($ticket);
            $prize->setDrawDate(new \DateTimeImmutable());
            $drawn = true;

            return $ticket;
        });

        // Sends email to the winner, once the draw is written
        if ($drawn) {
            $this->messageBus->dispatch(new LotteryWinningTicketMessage($prize->getId()));
        }

        return $winningTicket;
    }

    // A ticket of the lottery picked at random among those holding none of its prizes, null when none is left
    private function pickTicket(Lottery $lottery): ?LotteryTicket
    {
        // Winning tickets are excluded up front, as redrawing never ended; compared by identity since unflushed ids are null
        $alreadyWon = [];
        foreach ($lottery->getPrizes() as $existingPrize) {
            if (null !== $existingPrize->getWinningTicket()) {
                $alreadyWon[] = $existingPrize->getWinningTicket();
            }
        }

        $tickets = array_values(array_filter(
            $this->ticketRepository->findBy(['lottery' => $lottery]),
            static fn (LotteryTicket $ticket): bool => !\in_array($ticket, $alreadyWon, true),
        ));

        if ([] === $tickets) {
            return null;
        }

        // Shuffles randomly the tickets
        $shuffles = random_int(3, 10);
        for ($i = 0; $i < $shuffles; ++$i) {
            shuffle($tickets);
        }

        // Selects a random ticket
        return $tickets[array_rand($tickets)];
    }
}
