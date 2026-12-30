<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Twig\Extension;

use c975L\ConfigBundle\Service\LocalizedRouteNegotiator;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslator;
use c975L\UiBundle\Entity\Block;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

// Resolves campaigns at render time, blocks storing only display options so they never go stale
class CrowdfundingBlockExtension implements ResetInterface
{
    // Routes blocks read their campaign from, preview included so a campaign is composed before opening
    private const array CROWDFUNDING_ROUTES = ['crowdfunding_display', 'crowdfunding_preview'];

    /** @var array<string, ?Crowdfunding> */
    private array $bySlug = [];

    /** @var ?list<Crowdfunding> */
    private ?array $campaigns = null;

    public function __construct(
        private readonly CrowdfundingRepository $crowdfundingRepository,
        private readonly RequestStack $requestStack,
        private readonly LocalizedRouteNegotiator $negotiator,
        private readonly CrowdfundingTranslator $crowdfundingTranslator,
    ) {
    }

    // The campaign the page being rendered is about, read from the request: a block of this bundle placed anywhere else answers null, its template then rendering nothing rather than half a section
    #[AsTwigFunction('crowdfunding_block_campaign')]
    public function getCampaign(): ?Crowdfunding
    {
        $slug = $this->currentSlug();

        if (null === $slug) {
            return null;
        }

        // The campaign the controller already read, when it is the one the route names
        $current = $this->requestStack->getCurrentRequest()?->attributes->get('crowdfunding');
        if ($current instanceof Crowdfunding && $slug === $current->getSlug()) {
            return $current;
        }

        return $this->bySlug[$slug] ??= $this->crowdfundingRepository->findOneBySlug($slug);
    }

    // Visible campaigns in back-office order, same query as /crowdfunding, read from the repository off campaign routes
    /**
     * @return list<Crowdfunding>
     */
    #[AsTwigFunction('crowdfunding_block_campaigns')]
    public function getCampaigns(?int $max = null): array
    {
        // Translated on the first read and only then: the titles a card prints follow the language the page is read in, as the /crowdfunding page's do (see CrowdfundingTranslator::apply)
        if (null === $this->campaigns) {
            $this->campaigns = $this->crowdfundingRepository->findAllSorted();
            $this->crowdfundingTranslator->apply($this->campaigns);
        }

        $campaigns = $this->campaigns;

        return null !== $max && $max > 0 ? \array_slice($campaigns, 0, $max) : $campaigns;
    }

    // Every kind held by a campaign, two levels of slots included: what a hardcoded section of crowdfunding/display.html.twig reads to step aside once the editor has placed the block taking it over
    /**
     * @param iterable<Block> $blocks
     *
     * @return list<string>
     */
    #[AsTwigFunction('crowdfunding_block_sheet_kinds')]
    public function getSheetKinds(iterable $blocks): array
    {
        $kinds = [];
        foreach ($blocks as $block) {
            $kinds[] = (string) $block->getKind();
            foreach ($block->getSlots() as $slot) {
                $kinds[] = (string) $slot->getKind();
                foreach ($slot->getSlots() as $nested) {
                    $kinds[] = (string) $nested->getKind();
                }
            }
        }

        return array_values(array_unique($kinds));
    }

    // Dropped between two requests, a worker runtime (FrankenPHP, RoadRunner...) keeping this service alive from one to the next - the campaign read for one visitor would otherwise be served to the next
    public function reset(): void
    {
        $this->bySlug = [];
        $this->campaigns = null;
    }

    // The campaign of the page being rendered, and only there: a block placed on a page that is not a campaign has no campaign to show
    private function currentSlug(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request || !\in_array($this->negotiator->bareRoute($request), self::CROWDFUNDING_ROUTES, true)) {
            return null;
        }

        $slug = $request->attributes->get('slug');

        return \is_string($slug) && '' !== $slug ? $slug : null;
    }
}
