<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Email;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailTemplateRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

// Shared EmailSendRequest builder for the three campaign emails, sent by UiBundle's EmailService, deliberately no interface
class CrowdfundingEmailFactory
{
    // Campaign email fragments from templates/emails/slots/, each rendering empty when it has nothing to show
    private const array SLOTS = [
        'order_link',
        'counterparts',
        'delivery',
        'tickets',
        'prize',
    ];

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly EmailTemplateRenderer $emailTemplateRenderer,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
    ) {
    }

    // Composes from the site's EmailTemplate row or CrowdfundingEmailTemplateProvider's wording, with no Twig body to keep in step
    /**
     * @param array<string, mixed> $context what the slots are rendered from
     *
     * @throws \LogicException when neither exists, which no installed CrowdfundingBundle can produce: the
     *                         declaration is this bundle's own, so its absence means a half-installed package and a
     *                         silent blank email is the worse of the two answers
     */
    public function create(string $template, string $subjectKey, string $to, array $context = [], ?string $locale = null, string $subjectSuffix = ''): EmailSendRequest
    {
        $html = $this->emailTemplateRenderer->renderNamed($template, $this->variables($context), $locale);

        if (null === $html) {
            throw new \LogicException(sprintf('No email template named "%s" is declared or stored, so this email has no body to send.', $template));
        }

        return new EmailSendRequest(
            subject: $this->buildSubject($subjectKey, $subjectSuffix, $locale),
            context: [],
            html: $html,
            from: $this->config('shop-email-from'),
            fromName: $this->config('shop-email-from-name'),
            to: $to,
            replyTo: $this->config('shop-email-reply-to'),
            replyToName: $this->config('shop-email-reply-to-name'),
            bcc: $this->config('shop-email-bcc'),
            wrapLayout: false,
        );
    }

    // Fragments for the slot blocks and scalars for the "{{ key }}" placeholders
    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, scalar|array<string, mixed>>
     */
    private function variables(array $context): array
    {
        $slots = [];
        foreach (self::SLOTS as $name) {
            $slots[$name] = trim($this->twig->render('@c975LCrowdfunding/emails/slots/' . $name . '.html.twig', $context));
        }

        return array_filter($context, is_scalar(...)) + ['slots' => $slots];
    }

    // "Boutique <nom du site> - <ce dont il s'agit>", the shape every email of the checkout has. "label.shop" is read in PaymentBundle's catalogue, the bundle that declares the "shop-name" key beside it
    private function buildSubject(string $subjectKey, string $suffix, ?string $locale): string
    {
        $subject = $this->translator->trans('label.shop', [], 'payment', $locale)
            . ' ' . $this->configService->get('shop-name')
            . ' - ' . $this->translator->trans($subjectKey, [], 'crowdfunding', $locale);

        return '' === $suffix ? $subject : $subject . ' - ' . $suffix;
    }

    // Blank keys (even spaces) become null so UiBundle falls back on the site-wide "email-*" address
    private function config(string $key): ?string
    {
        return trim((string) $this->configService->get($key)) ?: null;
    }
}
