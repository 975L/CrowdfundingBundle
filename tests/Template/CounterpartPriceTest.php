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

// What a tier is announced at: the price the basket charges, never one rounded to the euro
class CounterpartPriceTest extends TestCase
{
    // Written short, "7 €" yet "7,50 €", through PaymentBundle's filter
    public function testThePriceIsWrittenShortAndNotRounded(): void
    {
        $template = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/components/Crowdfunding/Counterpart.html.twig');

        $this->assertStringContainsString('{{ counterpart.price|payment_short_price(counterpart.currency) }}', $template);
        $this->assertStringNotContainsString('fraction_digit', $template);
    }
}
