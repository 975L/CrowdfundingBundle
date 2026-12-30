<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Management;

use c975L\ConfigBundle\Management\SitemapProviderInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Service\LocalizedUrlGenerator;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\CrowdfundingBundle\Service\CrowdfundingServiceInterface;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslatedLocales;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslator;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// Adds crowdfunding pages to sitemap-crowdfunding.xml, excluding lotteries with id urls
class CrowdfundingSitemapProvider implements SitemapProviderInterface
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly CrowdfundingServiceInterface $crowdfundingService,
        private readonly CrowdfundingTranslatedLocales $translatedLocales,
        private readonly CrowdfundingTranslator $crowdfundingTranslator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SiteLocales $siteLocales,
    ) {
    }

    public function getSitemapName(): string
    {
        return 'crowdfunding';
    }

    // Absolute urls only once "site-url" is set, each language version declaring the whole group
    public function getUrls(): array
    {
        $urlRoot = rtrim((string) $this->configService->get('site-url'), '/');
        if ('' === $urlRoot) {
            return [];
        }

        $urls = $this->localized([
            'lastmod' => date('Y-m-d'),
            'changefreq' => 'weekly',
            'priority' => 8,
        ], $urlRoot . '/crowdfunding', $this->alternates($urlRoot, 'crowdfunding_index', [], $this->translatedLocales->forIndex()));

        // Every language of every campaign read ahead, so naming each one's group below costs one query per language rather than one per campaign
        $campaigns = $this->crowdfundingService->findAllSorted();
        $this->crowdfundingTranslator->preloadEveryLanguage($campaigns);

        foreach ($campaigns as $crowdfunding) {
            $slug = $crowdfunding->getSlug();
            if (null === $slug || '' === $slug) {
                continue;
            }

            // A campaign still collecting changes often (news, counters); a finished one is an archive page that no longer moves
            $isRunning = null === $crowdfunding->getEndDate() || $crowdfunding->getEndDate() >= new \DateTimeImmutable('today');

            // Group names only languages the title is written in, else search engines get writing-language words as others
            $urls = [...$urls, ...$this->localized([
                'lastmod' => ($crowdfunding->getModification() ?? $crowdfunding->getCreation())?->format('Y-m-d') ?? date('Y-m-d'),
                'changefreq' => $isRunning ? 'daily' : 'yearly',
                'priority' => $isRunning ? 8 : 4,
            ], $urlRoot . '/crowdfunding/' . $slug, $this->alternates($urlRoot, 'crowdfunding_display', ['slug' => $slug], $this->crowdfundingTranslator->translatedLocales($crowdfunding)))];
        }

        return $urls;
    }

    // One entry per language with the whole group, writing language first so single-language output is unchanged
    /**
     * @param array<string, mixed>  $url
     * @param array<string, string> $alternates
     *
     * @return list<array<string, mixed>>
     */
    private function localized(array $url, string $canonical, array $alternates): array
    {
        return array_map(
            static fn (string $loc): array => ['loc' => $loc, ...$url, 'alternates' => $alternates],
            [] === $alternates ? [$canonical] : array_values($alternates),
        );
    }

    // hreflang => url per language, empty for one; uses the router since cron has no request
    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $locales
     *
     * @return array<string, string>
     */
    private function alternates(string $urlRoot, string $route, array $parameters, array $locales): array
    {
        $default = $this->siteLocales->getDefaultLocale();
        if (\count($locales) < 2 || !\in_array($default, $locales, true)) {
            return [];
        }

        $alternates = [];
        foreach ($locales as $locale) {
            try {
                $alternates[$locale] = $urlRoot . ($locale === $default
                    ? $this->urlGenerator->generate($route, $parameters)
                    : $this->urlGenerator->generate($route . LocalizedUrlGenerator::LOCALIZED_SUFFIX, $parameters + ['_locale' => $locale]));
            } catch (RoutingExceptionInterface) {
                // No localised twin, or none answering for these parameters: there is no group to declare rather than a sitemap that cannot be written at all
                return [];
            }
        }

        return $alternates;
    }
}
