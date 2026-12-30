<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Email;

use c975L\UiBundle\Contract\EmailTemplateProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The three campaign emails as editable templates: sentences from translations, computed fragments as slots, empty ones hidden
class CrowdfundingEmailTemplateProvider implements EmailTemplateProviderInterface
{
    // Shipped languages are listed, not from kernel.enabled_locales, else fallback would seed rows in the wrong language
    private const array LOCALES = ['fr', 'en', 'es'];

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getEmailTemplates(): array
    {
        $templates = [];
        foreach (self::LOCALES as $locale) {
            foreach ($this->structure($locale) as $name => $blocks) {
                $templates[$name][$locale] = $blocks;
            }
        }

        return $templates;
    }

    /**
     * @return array<string, list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string}>>
     */
    private function structure(string $locale): array
    {
        return [
            // Sent once the payment is confirmed, to whoever paid
            'crowdfunding_contribution' => [
                $this->text('label.contribution_thanks', $locale),
                $this->slot('order_link'),
                $this->text('label.contribution_counterparts_reminder', $locale),
                $this->slot('counterparts'),
                $this->slot('delivery'),
            ],
            // Every ticket the contribution earned, in one email: a counterpart entitling to ten of them would otherwise fill the contributor's inbox
            'lottery_tickets' => [
                $this->text('text.lottery_reminder', $locale),
                $this->slot('tickets'),
                $this->text('label.good_luck', $locale),
            ],
            // Sent to the holder of the drawn ticket, from the draw itself rather than from any request of theirs
            'lottery_ticket_winner' => [
                $this->text('text.lottery_ticket_winner', $locale),
                $this->slot('prize'),
                $this->text('label.follow_up', $locale),
            ],
        ];
    }

    /** @return array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string} */
    private function text(string $key, string $locale): array
    {
        return ['text', null, null, $this->translator->trans($key, [], 'crowdfunding', $locale), null, null];
    }

    /** @return array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string} */
    private function slot(string $name): array
    {
        return ['slot', null, null, null, $name, null];
    }
}
