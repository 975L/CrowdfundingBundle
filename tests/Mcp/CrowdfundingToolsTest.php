<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingContributorCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Mcp\CrowdfundingCampaignTools;
use c975L\CrowdfundingBundle\Mcp\CrowdfundingPartTools;
use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use c975L\CrowdfundingBundle\Service\CrowdfundingTrash;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

// The campaign tools: added hidden by an editor, its goal and what it sells an administrator's, nothing a contributor paid for or a draw gave deleted
class CrowdfundingToolsTest extends TestCase
{
    private Crowdfunding $campaign;

    protected function setUp(): void
    {
        $this->campaign = new Crowdfunding()->setTitle('item-1')->setSlug('item-1')->setCurrency('eur');
    }

    // A campaign added hidden in the shop's currency, its slug numbered past one taken
    public function testCreate(): void
    {
        $persisted = [];
        $repository = $this->createStub(CrowdfundingRepository::class);
        $repository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Crowdfunding => 'item-1' === $criteria['slug'] ? new Crowdfunding() : null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->assertSame('item-1-2', $this->campaignTools(['site-role-editor'], $repository, $entityManager)->create('Item 1', 'author-1')['slug']);
        $this->assertTrue($persisted[0]->isHidden());
        $this->assertSame('eur', $persisted[0]->getCurrency());
    }

    // The goal and the bin an administrator's, a campaign restored only from the bin
    public function testSettingsAndBin(): void
    {
        $editor = $this->campaignTools(['site-role-editor']);
        $this->assertStringContainsString('administrator', $this->refusal(static fn (): array => $editor->settings(1, 500000)));
        $this->assertStringContainsString('administrator', $this->refusal(static fn (): array => $editor->toBin(1)));

        $admin = $this->campaignTools();
        $admin->settings(1, 500000, begin: '2026-12-01');
        $this->assertSame(500000, $this->campaign->getAmountGoal());
        $this->assertStringContainsString('in the recycle bin', $this->refusal(static fn (): array => $admin->restore(1)));
        $admin->toBin(1);
        $admin->restore(1);
        $this->assertFalse($this->campaign->isDeleted());
    }

    // A day read as YYYY-MM-DD, empty to clear it, anything else refused
    public function testDays(): void
    {
        $admin = $this->campaignTools();
        $admin->settings(1, begin: '2026-12-01');
        $this->assertSame('2026-12-01', $this->campaign->getBeginDate()?->format('Y-m-d'));

        $admin->settings(1, begin: ' ');
        $this->assertNull($this->campaign->getBeginDate());
        $this->assertStringContainsString('YYYY-MM-DD', $this->refusal(static fn (): array => $admin->settings(1, end: '2026-02-30')));
    }

    // An editor writes a counterpart's words, its price and a new one an administrator's, one a contributor paid for never deleted
    public function testCounterparts(): void
    {
        $counterpart = new CrowdfundingCounterpart()->setTitle('item-2')->setDescription('description-2')->setPrice(1000);
        new \ReflectionProperty(CrowdfundingCounterpart::class, 'id')->setValue($counterpart, 4);
        $this->campaign->addCounterpart($counterpart);

        $this->partTools(['site-role-editor'])->saveCounterpart(1, 4, ['description' => 'description-3']);
        $this->assertSame('description-3', $counterpart->getDescription());
        $this->assertStringContainsString('administrator', $this->refusal(fn (): array => $this->partTools(['site-role-editor'])->saveCounterpart(1, 4, ['price' => 2000])));
        $this->assertStringContainsString('administrator', $this->refusal(fn (): array => $this->partTools(['site-role-editor'])->saveCounterpart(1, null, ['title' => 'item-3'])));
        $this->assertStringContainsString('title, description and price', $this->refusal(fn (): array => $this->partTools()->saveCounterpart(1, null, ['title' => 'item-3'])));

        new \ReflectionProperty(CrowdfundingCounterpart::class, 'contributorCounterparts')->getValue($counterpart)->add(new CrowdfundingContributorCounterpart());
        $this->assertStringContainsString('paid for', $this->refusal(fn (): array => $this->partTools()->deleteCounterpart(1, 4)));
    }

    // Zero withdraws a counterpart from sale, it never lifts its limit as null does
    public function testAZeroQuantityWithdrawsTheCounterpart(): void
    {
        $counterpart = $this->limitedCounterpart();

        $this->partTools()->saveCounterpart(1, 4, ['limitedQuantity' => 0]);
        $this->assertSame(0, $counterpart->getLimitedQuantity());

        $this->partTools()->saveCounterpart(1, 4, ['limitedQuantity' => null]);
        $this->assertNull($counterpart->getLimitedQuantity());
    }

    // A counterpart of the campaign, id 4, offered five times
    private function limitedCounterpart(): CrowdfundingCounterpart
    {
        $counterpart = new CrowdfundingCounterpart()->setTitle('item-2')->setDescription('description-2')->setPrice(1000)->setLimitedQuantity(5);
        new \ReflectionProperty(CrowdfundingCounterpart::class, 'id')->setValue($counterpart, 4);
        $this->campaign->addCounterpart($counterpart);

        return $counterpart;
    }

    // A decimal is refused rather than cut down to the whole number below
    public function testADecimalQuantityIsRefused(): void
    {
        $counterpart = $this->limitedCounterpart();

        $this->assertStringContainsString('whole number', $this->refusal(fn (): array => $this->partTools()->saveCounterpart(1, 4, ['limitedQuantity' => '1.9'])));
        $this->assertSame(5, $counterpart->getLimitedQuantity());
    }

    // A lottery's prizes replaced while no ticket is drawn, a lottery holding tickets never deleted
    public function testLotteries(): void
    {
        $lottery = new Lottery();
        new \ReflectionProperty(Lottery::class, 'id')->setValue($lottery, 5);
        $this->campaign->addLottery($lottery);
        $tools = $this->partTools();

        $tools->saveLottery(1, 5, 'item-4', '2026-12-31', true, [['title' => 'prize-1'], ['title' => 'prize-2', 'description' => 'description-4']]);
        $this->assertCount(2, $lottery->getPrizes());
        $this->assertSame(2, $lottery->getPrizes()->last()->getRank());

        $lottery->addTicket(new LotteryTicket());
        $this->assertStringContainsString('holds tickets', $this->refusal(static fn (): array => $tools->saveLottery(1, 5, prizes: [])));
        $this->assertStringContainsString('holds tickets', $this->refusal(static fn (): array => $tools->deleteLottery(1, 5)));
    }

    // A news added dated today by an administrator alone, a news having no draft, its words required
    public function testNews(): void
    {
        $this->assertStringContainsString('administrator', $this->refusal(fn (): array => $this->partTools(['site-role-editor'])->addNews(1, 'item-5', 'content-5')));
        $this->partTools()->addNews(1, 'item-5', 'content-5');

        $this->assertCount(1, $this->campaign->getNews());
        $this->assertStringContainsString('title and its content', $this->refusal(fn (): array => $this->partTools()->addNews(1, ' ', 'content-5')));
    }

    // The campaign tools for an account holding the role entries given
    /** @param list<string> $roles */
    private function campaignTools(array $roles = ['site-role-editor', 'site-role-admin'], ?CrowdfundingRepository $repository = null, ?EntityManagerInterface $entityManager = null): CrowdfundingCampaignTools
    {
        return new CrowdfundingCampaignTools($this->guard($roles), $repository ?? $this->repository(), $this->createStub(CrowdfundingTrash::class), $entityManager ?? $this->createStub(EntityManagerInterface::class), $this->config());
    }

    // The part tools for an account holding the role entries given
    /** @param list<string> $roles */
    private function partTools(array $roles = ['site-role-editor', 'site-role-admin']): CrowdfundingPartTools
    {
        return new CrowdfundingPartTools($this->guard($roles), $this->repository(), $this->createStub(EntityManagerInterface::class));
    }

    // The campaign of the test found as 1
    private function repository(): CrowdfundingRepository
    {
        $repository = $this->createStub(CrowdfundingRepository::class);
        $repository->method('find')->willReturnCallback(fn (mixed $id): ?Crowdfunding => 1 === $id ? $this->campaign : null);

        return $repository;
    }

    // The guard of an account holding the role entries given
    /** @param list<string> $roles */
    private function guard(array $roles): McpGuard
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $role): bool => \in_array(substr($role, 5), $roles, true));
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        return new McpGuard($security, $this->config(), $validator);
    }

    // Each role entry naming a role of its own, the shop charging in euros
    private function config(): ConfigServiceInterface
    {
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturnCallback(static fn (string $key): string => 'shop-currency' === $key ? 'EUR' : 'ROLE_' . $key);

        return $config;
    }

    // The message of the refusal a call ends on, the test failed when it ends on none
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        $this->fail('The call was not refused.');
    }
}
