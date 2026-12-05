<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Template;

use PHPUnit\Framework\TestCase;

// The slots where the sections other bundles add to a campaign are drawn (see UiBundle's PageSectionRuntime). Nothing renders here, so the calls are read where they are written
class DisplayPageSectionsTest extends TestCase
{
    // After the presentation, then the closing call taking what no slot took, both in the column that is read
    public function testThePageNamesItsSlotThenClosesThem(): void
    {
        $page = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/crowdfunding/display.html.twig');
        $main = strpos($page, '<div class="crowdfunding-main">');
        $presentation = strpos($page, "ui_page_sections('crowdfunding', crowdfunding, 'presentation')");
        $closing = strpos($page, "ui_page_sections('crowdfunding', crowdfunding) }}");

        $this->assertNotFalse($main);
        $this->assertNotFalse($presentation);
        $this->assertNotFalse($closing);
        $this->assertLessThan($presentation, $main);
        $this->assertLessThan($closing, $presentation);
        $this->assertLessThan(strpos($page, 'crowdfunding-support'), $closing);
    }
}
