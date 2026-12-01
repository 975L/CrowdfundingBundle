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
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use c975L\CrowdfundingBundle\Service\CrowdfundingTrash;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Component\String\Slugger\AsciiSlugger;

// The campaigns as their screen keeps them: an editor adds one hidden and writes its author; its goal, currency and dates, showing it and the recycle bin are an administrator's
class CrowdfundingCampaignTools
{
    use McpDayTrait;

    public function __construct(
        private readonly McpGuard $guard,
        private readonly CrowdfundingRepository $repository,
        private readonly CrowdfundingTrash $trash,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    /** @return iterable<McpTool> */
    public function getMcpTools(): iterable
    {
        yield new McpTool('crowdfunding_create', 'Add a hidden campaign', 'Adds a campaign, hidden, with its title and its author\'s name, in the shop\'s currency and without a goal, until an administrator sets them and shows it.', $this->create(...), true);
        yield new McpTool('crowdfunding_author_edit', 'Write a campaign\'s author', 'Changes only the author\'s name or website given of a campaign, the website empty to clear it.', $this->author(...), true);
        yield new McpTool('crowdfunding_settings_edit', 'Set a campaign\'s goal', 'For an administrator: changes only the goal in cents, the currency, or the first and last days (YYYY-MM-DD, empty for none) given of a campaign.', $this->settings(...), true);
        yield new McpTool('crowdfunding_visibility', 'Show or hide a campaign', 'For an administrator: shows a campaign on the site or hides it.', $this->visibility(...), true);
        yield new McpTool('crowdfunding_trashed', 'Recycle bin', 'For an administrator: the campaigns in the recycle bin.', $this->trashed(...));
        yield new McpTool('crowdfunding_trash', 'Put in the bin', 'For an administrator: puts a campaign in the recycle bin, its page answering 410 until restored.', $this->toBin(...), true, true);
        yield new McpTool('crowdfunding_restore', 'Restore', 'For an administrator: brings a campaign of the recycle bin back.', $this->restore(...), true);
        yield new McpTool('crowdfunding_purge', 'Delete for good', 'For an administrator: removes a campaign of the recycle bin for good with everything it holds, its url answering 410 for good.', $this->purge(...), true, true);
    }

    // A campaign added hidden, its slug made from its title and kept unique, its other texts left to be written
    /**
     * @param string $title  title of the campaign
     * @param string $author name of its author
     *
     * @return array{id: ?int, slug: ?string}
     */
    public function create(string $title, string $author): array
    {
        $this->guard->role('site-role-editor', 'This account may not work on the campaigns.');
        if ('' === trim($title) || '' === trim($author)) {
            throw new ToolCallException('A campaign takes its title and its author\'s name.');
        }
        $now = new \DateTimeImmutable();
        $campaign = new Crowdfunding()
            ->setTitle(trim($title))
            ->setSlug($this->slug(trim($title)))
            ->setAuthorName(trim($author))
            ->setAuthorPresentation('')
            ->setDescription('')
            ->setUseFor('')
            ->setAmountGoal(0)
            ->setCurrency(strtolower(trim((string) $this->configService->get('shop-currency'))) ?: 'eur')
            ->setHidden(true)
            ->setCreation($now)
            ->setModification($now);
        $this->guard->valid($campaign);
        $this->entityManager->persist($campaign);
        $this->entityManager->flush();

        return ['id' => $campaign->getId(), 'slug' => $campaign->getSlug()];
    }

    // A campaign's author name or website changed, only those given
    /**
     * @param int     $crowdfunding id of the campaign
     * @param ?string $name         the author's name
     * @param ?string $website      the author's website, an http(s) url, empty to clear it
     *
     * @return array{id: ?int}
     */
    public function author(int $crowdfunding, ?string $name = null, ?string $website = null): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-editor');
        if (null !== $name && '' !== trim($name)) {
            $campaign->setAuthorName(trim($name));
        }
        if (null !== $website) {
            $campaign->setAuthorWebsite('' === trim($website) ? null : trim($website));
        }

        return $this->save($campaign);
    }

    // A campaign's goal, currency or days changed, only those given
    /**
     * @param int     $crowdfunding id of the campaign
     * @param ?int    $goal         the goal in cents
     * @param ?string $currency     its currency, as "eur"
     * @param ?string $begin        its first day, YYYY-MM-DD, empty for none
     * @param ?string $end          its last day, YYYY-MM-DD, empty for none
     *
     * @return array{id: ?int}
     */
    public function settings(int $crowdfunding, ?int $goal = null, ?string $currency = null, ?string $begin = null, ?string $end = null): array
    {
        $campaign = $this->campaign($crowdfunding, 'site-role-admin');
        if (null !== $goal) {
            $campaign->setAmountGoal($goal >= 0 ? $goal : throw new ToolCallException('The goal is not negative.'));
        }
        if (null !== $currency && '' !== trim($currency)) {
            $campaign->setCurrency(strtolower(trim($currency)));
        }
        if (null !== $begin) {
            $campaign->setBeginDate(self::day($begin));
        }
        if (null !== $end) {
            $campaign->setEndDate(self::day($end));
        }

        return $this->save($campaign);
    }

    // A campaign shown or hidden
    /**
     * @param int  $crowdfunding id of the campaign
     * @param bool $hidden       true to hide it, false to show it
     *
     * @return array{id: ?int}
     */
    public function visibility(int $crowdfunding, bool $hidden): array
    {
        return $this->save($this->campaign($crowdfunding, 'site-role-admin')->setHidden($hidden));
    }

    // The campaigns in the recycle bin
    /** @return list<array{id: ?int, title: ?string}> */
    public function trashed(): array
    {
        $this->guard->role('site-role-admin', 'Only an administrator works on the recycle bin.');

        return array_map(static fn (Crowdfunding $campaign): array => ['id' => $campaign->getId(), 'title' => $campaign->getTitle()], $this->repository->findBy(['isDeleted' => true], ['modification' => 'DESC']));
    }

    // A campaign put in the recycle bin
    /**
     * @param int $crowdfunding id of the campaign
     *
     * @return array{id: ?int}
     */
    public function toBin(int $crowdfunding): array
    {
        return $this->save($this->campaign($crowdfunding, 'site-role-admin')->setIsDeleted(true));
    }

    // A campaign of the recycle bin brought back
    /**
     * @param int $crowdfunding id of the campaign in the bin
     *
     * @return array{id: ?int}
     */
    public function restore(int $crowdfunding): array
    {
        return $this->save($this->campaign($crowdfunding, 'site-role-admin', true)->setIsDeleted(false));
    }

    // A campaign of the recycle bin removed for good through the screen's own service
    /**
     * @param int $crowdfunding id of the campaign in the bin
     *
     * @return array{id: int}
     */
    public function purge(int $crowdfunding): array
    {
        $this->trash->purge($this->entityManager, $this->campaign($crowdfunding, 'site-role-admin', true));

        return ['id' => $crowdfunding];
    }

    // A campaign by its id, in the bin or out of it as asked, refused unless the account holds the role named
    private function campaign(int $id, string $roleKey, bool $trashed = false): Crowdfunding
    {
        $this->guard->role($roleKey, 'site-role-admin' === $roleKey ? 'Only an administrator sets, shows or deletes a campaign.' : 'This account may not work on the campaigns.');
        $campaign = $this->repository->find($id);
        if (!$campaign instanceof Crowdfunding || $campaign->isDeleted() !== $trashed) {
            throw new ToolCallException(sprintf('No campaign %d%s.', $id, $trashed ? ' in the recycle bin' : ''));
        }

        return $campaign;
    }

    // A campaign checked and saved, its modification stamped
    /** @return array{id: ?int} */
    private function save(Crowdfunding $campaign): array
    {
        $campaign->setModification(new \DateTimeImmutable());
        $this->guard->valid($campaign);
        $this->entityManager->flush();

        return ['id' => $campaign->getId()];
    }

    // A slug from the title, a number added while another campaign holds it
    private function slug(string $title): string
    {
        $root = mb_substr(strtolower(new AsciiSlugger()->slug($title)->toString()), 0, 90) ?: 'crowdfunding';
        $slug = $root;
        $number = 2;
        while (null !== $this->repository->findOneBy(['slug' => $slug])) {
            $slug = $root . '-' . $number++;
        }

        return $slug;
    }
}
