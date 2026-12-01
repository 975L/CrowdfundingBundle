<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingNews;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryPrize;
use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// What a campaign holds, as its screen writes it: news added by an administrator, a news having no draft, counterparts whose words an editor writes and whose price and stock an administrator sets, lotteries an administrator keeps; what a contributor paid for or a draw already gave never deleted
class CrowdfundingPartTools
{
    use McpDayTrait;

    // What a counterpart sells, an administrator's
    private const array SALE = ['price', 'limitedQuantity', 'currency', 'requiresShipping', 'lotteryTickets'];

    public function __construct(
        private readonly McpGuard $guard,
        private readonly CrowdfundingRepository $repository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return iterable<McpTool> */
    public function getMcpTools(): iterable
    {
        yield new McpTool('crowdfunding_news_add', 'Add a news', 'For an administrator, a news having no draft: adds a news to a campaign with its title and content, dated today or on the day given, at once on the site when the campaign is visible.', $this->addNews(...), true);
        yield new McpTool('crowdfunding_news_delete', 'Delete a news', 'For an administrator: deletes a news of a campaign.', $this->deleteNews(...), true, true);
        yield new McpTool('crowdfunding_counterpart_save', 'Save a counterpart', 'Adds a counterpart to a campaign or changes only the fields given of one: title, description, expectedDelivery for an editor; price in cents, limitedQuantity, currency, requiresShipping, lotteryTickets for an administrator, a new one needing its price.', $this->saveCounterpart(...), true);
        yield new McpTool('crowdfunding_counterpart_delete', 'Delete a counterpart', 'For an administrator: deletes a counterpart no contributor paid for.', $this->deleteCounterpart(...), true, true);
        yield new McpTool('crowdfunding_lottery_save', 'Save a lottery', 'For an administrator: adds a lottery to a campaign or changes only its identifier, draw day (YYYY-MM-DD) or active switch, and its prizes, which replace the others while no ticket is drawn.', $this->saveLottery(...), true);
        yield new McpTool('crowdfunding_lottery_delete', 'Delete a lottery', 'For an administrator: deletes a lottery holding no ticket.', $this->deleteLottery(...), true, true);
    }

    // A news added to a campaign
    /**
     * @param int     $crowdfunding id of the campaign
     * @param string  $title        its title
     * @param string  $content      its content, html allowed
     * @param ?string $day          the day it is dated, YYYY-MM-DD, today when none
     *
     * @return array{id: ?int}
     */
    public function addNews(int $crowdfunding, string $title, string $content, ?string $day = null): array
    {
        // A news has no draft: written, it is on the campaign page and may be posted to the networks, so publishing it is an administrator's
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        if ('' === trim($title) || '' === trim($content)) {
            throw new ToolCallException('A news takes its title and its content.');
        }
        $now = new \DateTimeImmutable();
        $news = new CrowdfundingNews()->setTitle(trim($title))->setContent(trim($content))->setPublishedDate(self::day($day) ?? $now->setTime(0, 0))->setCreation($now)->setModification($now);
        $campaign->addNews($news);
        $this->guard->valid($news);
        $this->entityManager->persist($news);
        $this->entityManager->flush();

        return ['id' => $news->getId()];
    }

    // A news of a campaign deleted
    /**
     * @param int $crowdfunding id of the campaign
     * @param int $news         id of the news
     *
     * @return array{id: int}
     */
    public function deleteNews(int $crowdfunding, int $news): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        $campaign->removeNews($this->part($campaign->getNews(), $news, 'news'));
        $this->entityManager->flush();

        return ['id' => $news];
    }

    // A counterpart added or changed in the fields given, what it sells an administrator's
    /**
     * @param int                  $crowdfunding id of the campaign
     * @param ?int                 $counterpart  id of the counterpart changed, none to add one
     * @param array<string, mixed> $fields       among title, description, expectedDelivery, price, limitedQuantity, currency, requiresShipping and lotteryTickets
     *
     * @return array{id: ?int}
     */
    public function saveCounterpart(int $crowdfunding, ?int $counterpart = null, array $fields = []): array
    {
        $known = ['title', 'description', 'expectedDelivery', ...self::SALE];
        if ([] !== array_diff(array_keys($fields), $known)) {
            throw new ToolCallException(sprintf('The fields are among %s.', implode(', ', $known)));
        }
        $selling = null === $counterpart || [] !== array_intersect(array_keys($fields), self::SALE);
        $campaign = $this->campaign($crowdfunding, $selling ? 'site-role-admin' : 'site-role-editor');
        $row = null === $counterpart ? $this->newCounterpart($campaign, $fields) : $this->part($campaign->getCounterparts(), $counterpart, 'counterpart');
        self::fillCounterpart($row, $fields);
        $this->guard->valid($row);
        $this->entityManager->flush();

        return ['id' => $row->getId()];
    }

    // A counterpart deleted, one a contributor paid for kept
    /**
     * @param int $crowdfunding id of the campaign
     * @param int $counterpart  id of the counterpart
     *
     * @return array{id: int}
     */
    public function deleteCounterpart(int $crowdfunding, int $counterpart): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        $row = $this->part($campaign->getCounterparts(), $counterpart, 'counterpart');
        if (!$row->getContributors()->isEmpty()) {
            throw new ToolCallException('Contributors paid for this counterpart: it stays.');
        }
        $campaign->removeCounterpart($row);
        $this->entityManager->flush();

        return ['id' => $counterpart];
    }

    // A lottery added or changed, its prizes replaced while no ticket is drawn
    /**
     * @param int                         $crowdfunding id of the campaign
     * @param ?int                        $lottery      id of the lottery changed, none to add one
     * @param ?string                     $identifier   its name
     * @param ?string                     $drawDay      the day it is drawn, YYYY-MM-DD
     * @param ?bool                       $active       whether it gives tickets
     * @param ?list<array<string, mixed>> $prizes       each a title and a description, in their rank, replacing the others
     *
     * @return array{id: ?int}
     */
    public function saveLottery(int $crowdfunding, ?int $lottery = null, ?string $identifier = null, ?string $drawDay = null, ?bool $active = null, ?array $prizes = null): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        $row = null === $lottery ? $this->newLottery($campaign) : $this->part($campaign->getLotteries(), $lottery, 'lottery');
        if (null !== $identifier) {
            $row->setIdentifier(trim($identifier));
        }
        if (null !== $drawDay) {
            $row->setDrawDate(self::day($drawDay));
        }
        if (null !== $active) {
            $row->setIsActive($active);
        }
        if (null !== $prizes) {
            $this->replacePrizes($row, $prizes);
        }
        $this->guard->valid($row);
        $this->entityManager->flush();

        return ['id' => $row->getId()];
    }

    // A lottery deleted, one holding tickets kept with its draw
    /**
     * @param int $crowdfunding id of the campaign
     * @param int $lottery      id of the lottery
     *
     * @return array{id: int}
     */
    public function deleteLottery(int $crowdfunding, int $lottery): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        $row = $this->part($campaign->getLotteries(), $lottery, 'lottery');
        if (!$row->getTickets()->isEmpty()) {
            throw new ToolCallException('This lottery holds tickets: it stays with its draw.');
        }
        $campaign->removeLottery($row);
        $this->entityManager->flush();

        return ['id' => $lottery];
    }

    // A campaign by its id, out of the bin, refused unless the account holds the role named
    private function campaign(int $id, string $roleKey): Crowdfunding
    {
        $this->guard->role($roleKey, 'site-role-admin' === $roleKey ? 'Only an administrator does this to a campaign.' : 'This account may not work on the campaigns.');
        $campaign = $this->repository->find($id);
        if (!$campaign instanceof Crowdfunding || $campaign->isDeleted()) {
            throw new ToolCallException(sprintf('No campaign %d.', $id));
        }

        return $campaign;
    }

    // A row of one of the campaign's collections by its id
    /**
     * @template T of object
     *
     * @param iterable<T> $rows
     *
     * @return T
     */
    private function part(iterable $rows, int $id, string $what): object
    {
        foreach ($rows as $row) {
            if (method_exists($row, 'getId') && $row->getId() === $id) {
                return $row;
            }
        }

        throw new ToolCallException(sprintf('The campaign has no %s %d.', $what, $id));
    }

    // A new counterpart of the campaign, which takes its title, description and price
    /** @param array<string, mixed> $fields */
    private function newCounterpart(Crowdfunding $campaign, array $fields): CrowdfundingCounterpart
    {
        if (!isset($fields['title'], $fields['description'], $fields['price'])) {
            throw new ToolCallException('A new counterpart takes its title, description and price.');
        }
        $counterpart = new CrowdfundingCounterpart()->setCurrency((string) $campaign->getCurrency());
        $campaign->addCounterpart($counterpart);
        $this->entityManager->persist($counterpart);

        return $counterpart;
    }

    // The fields given set on the counterpart
    /** @param array<string, mixed> $fields */
    private static function fillCounterpart(CrowdfundingCounterpart $row, array $fields): void
    {
        $text = static fn (string $key): string => \is_scalar($fields[$key]) ? trim((string) $fields[$key]) : '';
        $number = static fn (string $key): int => is_numeric($fields[$key]) ? (int) $fields[$key] : throw new ToolCallException(sprintf('The %s is a whole number.', $key));
        $setters = [
            'title' => static fn () => $row->setTitle($text('title')),
            'description' => static fn () => $row->setDescription($text('description')),
            'expectedDelivery' => static fn () => $row->setExpectedDelivery($text('expectedDelivery') ?: null),
            'currency' => static fn () => $row->setCurrency(strtolower($text('currency'))),
            'price' => static fn () => $row->setPrice($number('price')),
            'limitedQuantity' => static fn () => $row->setLimitedQuantity($number('limitedQuantity') ?: null),
            'lotteryTickets' => static fn () => $row->setLotteryTickets($number('lotteryTickets')),
            'requiresShipping' => static fn () => $row->setRequiresShipping((bool) $fields['requiresShipping']),
        ];
        foreach (array_keys($fields) as $key) {
            $setters[$key]();
        }
    }

    // A new lottery of the campaign
    private function newLottery(Crowdfunding $campaign): Lottery
    {
        $now = new \DateTimeImmutable();
        $lottery = new Lottery()->setCreation($now)->setModification($now);
        $campaign->addLottery($lottery);
        $this->entityManager->persist($lottery);

        return $lottery;
    }

    // The prizes of a lottery replaced by those given, refused once a ticket is drawn
    /** @param list<array<string, mixed>> $prizes */
    private function replacePrizes(Lottery $lottery, array $prizes): void
    {
        if (!$lottery->getTickets()->isEmpty()) {
            throw new ToolCallException('This lottery holds tickets: its prizes stay as they are.');
        }
        foreach ($lottery->getPrizes()->toArray() as $prize) {
            $lottery->removePrize($prize);
        }
        foreach ($prizes as $rank => $prize) {
            $title = \is_scalar($prize['title'] ?? null) ? trim((string) $prize['title']) : '';
            $description = \is_scalar($prize['description'] ?? null) ? trim((string) $prize['description']) : '';
            $lottery->addPrize(new LotteryPrize()->setTitle($title)->setDescription('' === $description ? null : $description)->setRank($rank + 1));
        }
    }
}
