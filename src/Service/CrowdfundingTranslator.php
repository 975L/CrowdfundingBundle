<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingNews;
use c975L\CrowdfundingBundle\Entity\LotteryPrize;
use c975L\UiBundle\Contract\TranslatedRowInterface;
use c975L\UiBundle\Service\AbstractRowTranslator;

// What a campaign, its tiers, its follow-ups and its prizes say in another language, living beside the one row they belong to as a page's translations do (see SiteBundle's PageTranslator) - only what a visitor reads, never a slug, an amount, a name or a ticket number, and nothing at all on a single-language site
class CrowdfundingTranslator extends AbstractRowTranslator
{
    // The vocabulary this bundle's rows are named with, the way Page and Block name theirs - a plain string, no foreign key ever pointing at it (see UiBundle's Translation)
    public const string OWNER_CAMPAIGN = 'crowdfunding_campaign';

    public const string OWNER_COUNTERPART = 'crowdfunding_counterpart';

    public const string OWNER_NEWS = 'crowdfunding_news';

    public const string OWNER_PRIZE = 'crowdfunding_prize';

    // What a translation may cover of a campaign: its name, the story it tells, and what its author says of themselves
    public const array CAMPAIGN_FIELDS = ['title', 'description', 'authorPresentation'];

    // A tier's own name and description, and when it says it will be delivered - a sentence ("Mars 2027"), not a date
    public const array COUNTERPART_FIELDS = ['title', 'description', 'expectedDelivery'];

    public const array NEWS_FIELDS = ['title', 'content'];

    public const array PRIZE_FIELDS = ['title', 'description'];

    // What a row's translations are filed under
    public function owner(TranslatedRowInterface $row): string
    {
        return match (true) {
            $row instanceof Crowdfunding => self::OWNER_CAMPAIGN,
            $row instanceof CrowdfundingCounterpart => self::OWNER_COUNTERPART,
            $row instanceof CrowdfundingNews => self::OWNER_NEWS,
            $row instanceof LotteryPrize => self::OWNER_PRIZE,
            default => throw new \InvalidArgumentException(\sprintf('"%s" is not translated by this bundle.', $row::class)),
        };
    }

    // The texts a row of that kind may be translated in, its name first
    /** @return list<string> */
    public function fields(TranslatedRowInterface $row): array
    {
        return match (true) {
            $row instanceof Crowdfunding => self::CAMPAIGN_FIELDS,
            $row instanceof CrowdfundingCounterpart => self::COUNTERPART_FIELDS,
            $row instanceof CrowdfundingNews => self::NEWS_FIELDS,
            $row instanceof LotteryPrize => self::PRIZE_FIELDS,
            default => throw new \InvalidArgumentException(\sprintf('"%s" is not translated by this bundle.', $row::class)),
        };
    }
}
