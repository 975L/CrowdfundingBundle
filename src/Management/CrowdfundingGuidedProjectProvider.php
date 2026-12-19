<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Management;

use c975L\ConfigBundle\Management\AbstractGuidedProjectProvider;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\CrowdfundingBundle\Controller\Management\CrowdfundingCrudController;
use c975L\PaymentBundle\Controller\Management\BasketCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// This bundle's guided projects, running the 9000 block GuidedProjectProviderInterface reserves them - the same docblock stating every other bundle's, so a range is read there rather than recopied here. They follow the order a campaign is actually lived: the campaign itself, then the opening of it to the public, then what illustrates it, then what is offered in return, then the rest of its page, then the same campaign in another language, then its chronicle, then the lottery and the video of its draw, then the counterparts posted to the contributors, and last the two gestures that remove it. All but one open on the same screen, this bundle holding a single CRUD: a campaign carries its media, its counterparts, its news, its lottery and its blocks on its own edit form, so what tells the parcours apart is the fieldset they walk to, not the screen they open. The exception is the posting of the counterparts, which happens on PaymentBundle's orders, the contributions being baskets
class CrowdfundingGuidedProjectProvider extends AbstractGuidedProjectProvider
{
    protected const string TRANSLATION_DOMAIN = 'crowdfunding';

    public function __construct(
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly ConfigServiceInterface $configService,
        /** @var array<string, class-string> */
        #[Autowire(param: 'kernel.bundles')]
        private readonly array $bundles = [],
    ) {
    }

    public function getGuidedProjects(): array
    {
        return [
            $this->campaignProject(),
            $this->publishProject(),
            $this->mediaProject(),
            $this->counterpartProject(),
            $this->blocksProject(),
            $this->translateProject(),
            $this->newsProject(),
            $this->lotteryProject(),
            $this->drawVideoProject(),
            $this->counterpartsShippingProject(),
            $this->trashProject(),
        ];
    }

    // What everything else hangs from: a campaign is an amount to reach between two dates, and nothing below exists without it
    private function campaignProject(): array
    {
        return self::project('crowdfunding_campaign', 9010, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'new', 'highlight' => '.action-new'],
            ['key' => 'title', 'highlight' => '#Crowdfunding_title'],
            ['key' => 'slug', 'highlight' => '#Crowdfunding_slug'],
            ['key' => 'goal', 'highlight' => '#Crowdfunding_amountGoal'],
            ['key' => 'currency', 'highlight' => '#Crowdfunding_currency'],
            // One step per date, a highlight pointing at a single element and the two fields sharing no container
            ['key' => 'begin_date', 'highlight' => '#Crowdfunding_beginDate'],
            ['key' => 'end_date', 'highlight' => '#Crowdfunding_endDate'],
            // The <trix-editor> the field's own textarea is replaced by, not its id: EasyAdmin renders that textarea hidden (see its crud/form_theme.html.twig), so #Crowdfunding_description would point at something nobody sees
            ['key' => 'description', 'highlight' => 'trix-editor[input="Crowdfunding_description"]'],
            ['key' => 'author', 'highlight' => '#Crowdfunding_authorName'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // A campaign is written masked and stays out of everything until someone says otherwise: the switch is the last gesture of its preparation, and the preview is what one looks at before making it
    private function publishProject(): array
    {
        return self::project('crowdfunding_publish', 9015, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            // Only shown on a campaign still masked (see CrowdfundingCrudController::configureActions), which is exactly the one this parcours is about to open
            ['key' => 'preview', 'highlight' => '.action-preview'],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'hidden', 'highlight' => '#Crowdfunding_hidden'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            // The other half of the pair: the button that was a preview while the campaign was masked is the site's own page once it is not
            ['key' => 'visit', 'highlight' => '.action-viewOnSite'],
            ...$this->publishSocialSteps(),
            // Back onto the campaign's own form: the save two steps above returned to the listing, and the code is only drawn on the edit screen (see CrowdfundingCrudController::configureFields), so the step below would otherwise open on a screen its marker is not on
            ['key' => 'reopen', 'highlight' => '.action-edit'],
            // Last, and only here: the code is drawn from the campaign's public address, which is worth nothing while the campaign is still masked
            ['key' => 'qrcode', 'highlight' => '[data-crowdfunding-qrcode]'],
            ['key' => 'done'],
        ]);
    }

    // A campaign nobody can picture is a campaign nobody funds: the photographs and the video come before anything is asked for
    private function mediaProject(): array
    {
        return self::project('crowdfunding_media', 9020, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'cover', 'highlight' => '[data-crowdfunding-cover]'],
            ['key' => 'hero', 'highlight' => '[data-crowdfunding-hero]'],
            ['key' => 'photos', 'highlight' => '[data-crowdfunding-slides]'],
            ['key' => 'videos', 'highlight' => '[data-crowdfunding-videos]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // The one thing this bundle sells, and the one place a stock is stated: a counterpart is added to the basket like any other item, PaymentBundle taking the money from there
    private function counterpartProject(): array
    {
        return self::project('crowdfunding_counterpart', 9030, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'add', 'highlight' => '[data-crowdfunding-counterparts]'],
            // Same fold as the lottery parcours: the entry is opened before any step points at a field nested in it
            ['key' => 'expand', 'highlight' => '[data-crowdfunding-counterparts] .accordion-button'],
            ['key' => 'quantity', 'highlight' => '[data-crowdfunding-counterparts] .accordion-collapse.show [data-counterpart-quantity]'],
            // Without it the counterpart is digital, and its basket never reaches the shipping parcours
            ['key' => 'shipping', 'highlight' => '[data-crowdfunding-counterparts] .accordion-collapse.show [data-counterpart-shipping]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // Everything the form's own fields cannot say is said in blocks, the same editor the pages of the site are composed with
    private function blocksProject(): array
    {
        return self::project('crowdfunding_blocks', 9040, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            // The marker UiBundle's own row_attr builder lays on the field, the blocks collection printing no id of its own
            ['key' => 'add', 'highlight' => '[data-ui-sort-group="block"]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            // Said where the editor is composing, and nowhere else: the fourth kind of this bundle is the only one carrying no "contexts" (see config/services.yaml), so it is offered on the site's own pages rather than on a campaign's. No url and no marker - the screen it is placed on belongs to another bundle, and a step leading there would tie this parcours to it
            ['key' => 'listing'],
            ['key' => 'done'],
        ]);
    }

    // The same campaign said in another language, once its page is composed: its texts alone belong to a language, the goal, the currency and the dates being the same everywhere. Walked on the language screen, where the description is a plain textarea rather than a trix editor
    private function translateProject(): array
    {
        return self::project('crowdfunding_translate', 9042, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            // Only shown where the site declares more than one language, which is what the step's description says
            ['key' => 'action', 'highlight' => '.action-translate'],
            // Posted by ConfigBundle's own tab strip, which is what carries the "?contenu=xx" the language screens are read at
            ['key' => 'tabs', 'highlight' => '[data-content-locales]'],
            ['key' => 'title', 'highlight' => '#Crowdfunding_title'],
            ['key' => 'description', 'highlight' => '#Crowdfunding_description'],
            // The first assistant button on the screen is the story's, the title being a plain text field; drawn only once the assistant is set up, the step then costing only its highlight
            ['key' => 'assistant', 'highlight' => '.ai-rephrase__button'],
            ['key' => 'author', 'highlight' => '#Crowdfunding_authorPresentation'],
            ['key' => 'counterparts', 'highlight' => '[data-crowdfunding-counterparts]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // The chronicle of a campaign, once its page is composed: a follow-up is published from the public page, where its author reaches a form no back-office account is needed for, and only corrected or removed here - which is what this parcours walks. The publishing itself is the "publier-actualite-campagne" procedure, happening outside any screen a step could highlight
    private function newsProject(): array
    {
        return self::project('crowdfunding_news', 9045, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'fieldset', 'highlight' => '[data-crowdfunding-news]'],
            // Same fold as the counterpart and lottery parcours: the entry is opened before anything nested in it is read
            ['key' => 'expand', 'highlight' => '[data-crowdfunding-news] .accordion-button'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // A lottery is written here and drawn nowhere near here: the draw itself happens on the public page, which is why the parcours stops at the draw date rather than pretending to walk it
    private function lotteryProject(): array
    {
        return self::project('crowdfunding_lottery', 9050, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'add', 'highlight' => '[data-crowdfunding-lotteries]'],
            // EasyAdmin renders every saved entry of a collection as a Bootstrap accordion item folded onto its title, and a newly added one open (see its field-collection.js): the step says both, the lottery the reader just added being the open one
            ['key' => 'expand', 'highlight' => '[data-crowdfunding-lotteries] .accordion-button'],
            ['key' => 'prizes', 'highlight' => '[data-crowdfunding-lotteries] .accordion-collapse.show [data-lottery-prizes]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // What is left once the draw has been filmed. The filming itself is a procedure and not a parcours (see config/procedures.json): it happens on the public page, outside any screen a step could highlight, and the recording has to be running before the very click that ends it
    private function drawVideoProject(): array
    {
        return self::project('crowdfunding_draw_video', 9060, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            // The same folded accordion item as in the lottery parcours: the video field is nested in it, so the entry is opened before anything inside it is pointed at
            ['key' => 'lottery', 'highlight' => '[data-crowdfunding-lotteries] .accordion-button'],
            ['key' => 'upload', 'highlight' => '[data-crowdfunding-lotteries] .accordion-collapse.show [data-lottery-videos]'],
            // The way out for a file too heavy to upload: only a campaign's video carries an address, a lottery's taking a file and nothing else (see CrowdfundingVideo::$videoUrl, which LotteryVideo has no equivalent of)
            ['key' => 'youtube', 'highlight' => '[data-crowdfunding-videos]'],
            ['key' => 'save', 'description' => null, 'highlight' => '.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // The counterparts owed once the campaign is over, posted from PaymentBundle's orders screen rather than from this bundle's: a contribution is a basket, and the button marking its counterparts sent sits on that basket's row
    private function counterpartsShippingProject(): array
    {
        // The orders screen and the route marking a parcel sent both sit behind "site-role-admin" (see PaymentBundle's BasketCrudController and BasketController::itemsShipped())
        return self::project('crowdfunding_counterparts_shipping', 9065, $this->adminRoleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class)],
            ['key' => 'filter', 'highlight' => '.action-filterPaid'],
            ['key' => 'labels', 'highlight' => '.action-shippingLabels'],
            ['key' => 'send', 'highlight' => '.action-sendCounterparts'],
            ['key' => 'done'],
        ]);
    }

    // Deleting a campaign takes two gestures and two screens, which is the whole point: the first is undone from the recycle bin, the second is not undone at all
    private function trashProject(): array
    {
        // Deleting only moves a campaign to the recycle bin, which an editor may do - emptying it or pulling a campaign back out is "site-role-admin" (see CrowdfundingCrudController::grantActions()), so the whole parcours takes that role rather than ending on an access-denied page
        return self::project('crowdfunding_trash', 9070, $this->adminRoleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl()],
            // "Delete" only moves the campaign to the recycle bin here (see CrowdfundingCrudController::deleteEntity), which is why the parcours goes on rather than ending on it
            ['key' => 'delete', 'highlight' => '.action-delete'],
            ['key' => 'bin', 'highlight' => '.action-trash'],
            // Both buttons below only exist on a trashed row, so the parcours has the user open the recycle bin on the step before rather than pointing at them from the listing
            ['key' => 'restore', 'highlight' => '.action-restore'],
            ['key' => 'purge', 'highlight' => '.action-deletePermanently'],
            ['key' => 'done'],
        ]);
    }

    // Still on the listing the visit step left on: the column saying whether a post holds the campaign, drawn only where SocialBundle is there to publish (see UiBundle's SocialStatusCrudTrait, the column's class being "crowdfunding-social")
    /** @return list<array<string, string>> */
    private function publishSocialSteps(): array
    {
        if (!isset($this->bundles['c975LSocialBundle'])) {
            return [];
        }

        return [
            [
                'key' => 'crowdfunding_publish_social',
                'label' => 'label.guided_step_crowdfunding_publish_social',
                'description' => 'description.guided_step_crowdfunding_publish_social',
                'narration' => 'narration.guided_step_crowdfunding_publish_social',
                'highlight' => 'th.crowdfunding-social',
            ],
        ];
    }

    // The bar the whole CRUD sits behind, index to delete (see CrowdfundingCrudController::configureActions) - a campaign is written and opened by whoever writes the site
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-editor');
    }

    // The stricter bar, for the one parcours walking to the recycle bin's own two actions
    private function adminRoleNeeded(): string
    {
        return (string) $this->configService->get('site-role-admin');
    }

    // The one screen this bundle contributes: a campaign carries its media, its counterparts, its lottery and its blocks on its own form
    private function indexUrl(string $controller = CrowdfundingCrudController::class): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController($controller)
            ->setAction(Action::INDEX)
            ->generateUrl();
    }
}
