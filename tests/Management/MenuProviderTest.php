<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\CrowdfundingBundle\Controller\Management\CrowdfundingCrudController;
use c975L\CrowdfundingBundle\Management\MenuProvider;
use PHPUnit\Framework\TestCase;

class MenuProviderTest extends TestCase
{
    // The provider reads one key alone, the role the campaigns screen sits behind
    private function menuProvider(): MenuProvider
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('ROLE_EDITOR');

        return new MenuProvider($configService);
    }

    // Its own section rather than the shared "management" one, as Shop, Payment, Book and Social each keep theirs: a campaign is a surface of its own, not a screen of the site's administration
    public function testGetMenuSectionNamesTheBundleSection(): void
    {
        $this->assertSame(['label' => 'label.crowdfundings', 'translation_domain' => 'crowdfunding', 'icon' => 'fas fa-hand-holding-heart'], $this->menuProvider()->getMenuSection());
    }

    // One entry, the campaigns, from which counterparts, news, medias and the lottery are all edited as collections
    public function testGetMenusReturnsTheCampaignEntry(): void
    {
        $menus = $this->menuProvider()->getMenus();

        $this->assertCount(1, $menus);
        $this->assertSame(CrowdfundingCrudController::class, $menus['crowdfunding']['controller']);
        $this->assertSame('label.campaigns', $menus['crowdfunding']['label']);
        $this->assertSame('crowdfunding', $menus['crowdfunding']['translation_domain']);
    }

    // Onboarding tour shows a menu entry's label alone without description, which is the screen's welcome text
    public function testTheCampaignEntryCarriesWhatTheOnboardingTourReadsAndSpeaks(): void
    {
        $entry = $this->menuProvider()->getMenus()['crowdfunding'];

        $this->assertSame('label.info_crowdfunding', $entry['description']);
        $this->assertSame('narration.crowdfundings', $entry['narration']);
        // Role named since the default site-role-admin would hide the menu from site-role-editor users
        $this->assertSame('ROLE_EDITOR', $entry['role']);
    }

    // The public index, offered in the sidebar so an admin reaches the page a visitor sees without leaving the back office
    public function testGetLinksPointsToThePublicIndex(): void
    {
        $links = $this->menuProvider()->getLinks();

        $this->assertCount(1, $links);
        $this->assertSame('crowdfunding_index', $links['crowdfunding']['name']);
        $this->assertSame('crowdfunding', $links['crowdfunding']['translation_domain']);
        $this->assertSame('text.crowdfundings', $links['crowdfunding']['description']);
        $this->assertSame('narration.crowdfunding_index', $links['crowdfunding']['narration']);
    }
}
