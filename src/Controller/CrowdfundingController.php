<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Service\LocalizedRouteNegotiator;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingNews;
use c975L\CrowdfundingBundle\Service\CrowdfundingServiceInterface;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslatedLocales;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslator;
use c975L\UiBundle\Service\BlockRenderContext;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\Routing\Attribute\Route;

class CrowdfundingController extends AbstractController
{
    public function __construct(
        private readonly CrowdfundingServiceInterface $crowdfundingService,
        private readonly ConfigServiceInterface $configService,
        private readonly BlockRenderContext $blockRenderContext,
        private readonly LocalizedRouteNegotiator $negotiator,
        private readonly CrowdfundingTranslatedLocales $translatedLocales,
        private readonly CrowdfundingTranslator $crowdfundingTranslator,
    ) {
    }

    // Index in another language: the writing language keeps "/crowdfunding", others use "/{_locale}/crowdfunding" when declared
    #[Route(
        '/{_locale}/crowdfunding',
        name: 'crowdfunding_index_localized',
        requirements: ['_locale' => '%c975l_config.locales_pattern%'],
        methods: ['GET']
    )]
    #[Route(
        '/crowdfunding',
        name: 'crowdfunding_index',
        methods: ['GET']
    )]
    public function index(Request $request): Response
    {
        $askedLanguage = $this->negotiator->redirectToAskedLanguage($request, $this->translatedLocales->forIndex(), 'crowdfunding_index');
        if (null !== $askedLanguage) {
            return $this->negotiator->vary($request, $askedLanguage);
        }

        $crowdfundings = $this->crowdfundingService->findAllSorted();

        // Translated titles applied for this render only, not on postLoad, so the back office keeps the written text
        $this->crowdfundingTranslator->apply($crowdfundings);

        return $this->negotiator->vary($request, $this->render(
            '@c975LCrowdfunding/crowdfunding/index.html.twig',
            [
                'crowdfundings' => $crowdfundings,
            ]
        ));
    }

    // DISPLAY - the same campaign, in another language, answering in every language the site declares whether or not the campaign is translated (see CrowdfundingTranslatedLocales::forCrowdfunding)
    #[Route(
        '/{_locale}/crowdfunding/{slug}',
        name: 'crowdfunding_display_localized',
        requirements: [
            '_locale' => '%c975l_config.locales_pattern%',
            'slug' => '^([a-zA-Z0-9\-]*)',
        ],
        methods: ['GET', 'POST']
    )]
    #[Route(
        '/crowdfunding/{slug}',
        name: 'crowdfunding_display',
        requirements: ['slug' => '^([a-zA-Z0-9\-]*)'],
        methods: ['GET', 'POST']
    )]
    public function display(
        Request $request,
        #[MapEntity(expr: 'repository.findOneBySlug(slug)')]
        Crowdfunding $crowdfunding,
    ): Response {
        // Kept on the request for the blocks of the page, which would otherwise read the campaign a second time (see CrowdfundingBlockExtension::getCampaign())
        $request->attributes->set('crowdfunding', $crowdfunding);

        // Trashed campaigns answer 410, faster for search engines than 404, until deleted for good and redirected
        if ($crowdfunding->isDeleted()) {
            throw new GoneHttpException();
        }

        // A campaign not opened yet has nothing to say beyond that this url leads nowhere for now - 404 and not the 410 of the recycle bin, nothing having been taken away
        if ($crowdfunding->isHidden()) {
            throw $this->createNotFoundException();
        }

        $locales = $this->translatedLocales->forCrowdfunding($crowdfunding);

        // Guard kept as the one place refusing a language, placed before the news form so a 404 url writes nothing
        if (!$this->negotiator->isTranslated($request, $locales)) {
            throw $this->createNotFoundException();
        }

        $askedLanguage = $this->negotiator->redirectToAskedLanguage($request, $locales, 'crowdfunding_display', ['slug' => $crowdfunding->getSlug()]);
        if (null !== $askedLanguage) {
            return $this->negotiator->vary($request, $askedLanguage);
        }

        // Defines form
        $form = null;
        $user = $this->getUser();
        if ($user instanceof UserInterface && ($user->getId() === $crowdfunding->getUser()?->getId() || $this->isGranted($this->configService->get('site-role-editor')))) {
            $news = new CrowdfundingNews();
            $form = $this->crowdfundingService->createForm('news', $news);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $this->crowdfundingService->addNews($crowdfunding, $news);

                // Back to the url the editor was reading, bare or localised: naming crowdfunding_display would send one writing from "/en/crowdfunding/x" back into the writing language the day that url answers
                return $this->redirectToRoute(
                    (string) $request->attributes->get('_route'),
                    (array) $request->attributes->get('_route_params') + ['_fragment' => 'news']
                );
            }
        }

        // The campaign, its tiers, its follow-ups and the prizes of its draws in the language being read (see CrowdfundingTranslator::apply) - the prizes are listed on this page too, not only on the draw's own
        $this->crowdfundingTranslator->apply([$crowdfunding]);
        $this->crowdfundingTranslator->apply($crowdfunding->getCounterparts());
        $this->crowdfundingTranslator->apply($crowdfunding->getNews());
        foreach ($crowdfunding->getLotteries() as $lottery) {
            $this->crowdfundingTranslator->apply($lottery->getPrizes());
        }

        return $this->negotiator->vary($request, $this->render(
            '@c975LCrowdfunding/crowdfunding/display.html.twig',
            [
                'crowdfunding' => $crowdfunding,
                'form' => $form?->createView(),
            ]
        ));
    }

    // PREVIEW
    #[Route(
        '/crowdfunding/{slug}/preview',
        name: 'crowdfunding_preview',
        requirements: ['slug' => '^([a-zA-Z0-9\-]*)'],
        methods: ['GET'],
        priority: 1
    )]
    public function preview(
        Request $request,
        #[MapEntity(expr: 'repository.findOneBySlug(slug)')]
        Crowdfunding $crowdfunding,
    ): Response {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-editor'));
        $request->attributes->set('crowdfunding', $crowdfunding);

        // A preview shows what was just saved, and its html is not the public one - said before anything is rendered, the page being composed of cacheable blocks
        $this->blockRenderContext->disableCache();

        if ($crowdfunding->isDeleted()) {
            throw $this->createNotFoundException();
        }

        return $this->render(
            '@c975LCrowdfunding/crowdfunding/display.html.twig',
            [
                'crowdfunding' => $crowdfunding,
                'form' => null,
                'isPreview' => true,
            ]
        )->setPrivate();
    }
}
