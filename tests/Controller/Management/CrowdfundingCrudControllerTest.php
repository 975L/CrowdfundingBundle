<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Controller\Management;

use c975L\ConfigBundle\Entity\Redirect;
use c975L\ConfigBundle\Management\ContentLocaleScreen;
use c975L\ConfigBundle\Repository\RedirectRepository;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\CrowdfundingBundle\Controller\Management\CrowdfundingCrudController;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use c975L\CrowdfundingBundle\Entity\CrowdfundingContributor;
use c975L\CrowdfundingBundle\Entity\CrowdfundingContributorCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpart;
use c975L\CrowdfundingBundle\Entity\CrowdfundingCounterpartMedia;
use c975L\CrowdfundingBundle\Entity\CrowdfundingMedia;
use c975L\CrowdfundingBundle\Entity\CrowdfundingVideo;
use c975L\CrowdfundingBundle\Entity\Lottery;
use c975L\CrowdfundingBundle\Entity\LotteryTicket;
use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use c975L\CrowdfundingBundle\Service\CrowdfundingTranslator;
use c975L\CrowdfundingBundle\Service\CrowdfundingTrash;
use c975L\UiBundle\Contract\SocialContentStatusProviderInterface;
use c975L\UiBundle\Service\BlockMoveRowAttrBuilder;
use c975L\UiBundle\Service\QrCodeGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Context\CrudContext;
use EasyCorp\Bundle\EasyAdminBundle\Context\RequestContext;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// Guards what the back-office delete actually does to a campaign, and what a campaign removed for good leaves behind at its old url
class CrowdfundingCrudControllerTest extends TestCase
{
    // A media row added and saved with no file chosen is dropped rather than refused by the database, a media holding a file is kept
    public function testMediasSavedWithoutAFileAreDropped(): void
    {
        $kept = new CrowdfundingMedia()->setName('photo.webp');
        $counterpart = new CrowdfundingCounterpart()->setMedia(new CrowdfundingCounterpartMedia());
        $crowdfunding = new Crowdfunding()
            ->addSlide($kept)
            ->addSlide(new CrowdfundingMedia())
            ->addVideo(new CrowdfundingVideo())
            ->addCounterpart($counterpart)
        ;

        new \ReflectionMethod(CrowdfundingCrudController::class, 'dropEmptyMedias')->invoke($this->createController(), $crowdfunding);

        $this->assertSame([$kept], array_values($crowdfunding->getMedias()->toArray()));
        $this->assertCount(0, $crowdfunding->getVideos());
        $this->assertNull($counterpart->getMedia());
    }

    // Deleting only moves the campaign to the recycle bin: its rows, its medias and its files all stay where they are until the second, deliberate deletion
    public function testDeletingACampaignOnlyMovesItToTheRecycleBin(): void
    {
        $crowdfunding = new Crowdfunding()->setHidden(false);
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $this->createController()->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $crowdfunding);

        $this->assertTrue($crowdfunding->isDeleted());
        $this->assertTrue($crowdfunding->isHidden());
        $this->assertSame([], $removed);
        $this->assertSame(1, $flushed);
    }

    // From the bin, the batch action removes a campaign for good and leaves a 410 at its url - the message for the whole selection is TrashBatchDeleteTrait's, said once rather than per row
    public function testDeletingATrashedCampaignFromTheBinRemovesItForGood(): void
    {
        $crowdfunding = new Crowdfunding()->setSlug('sauver-les-chats')->setIsDeleted(true);
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $this->createController($this->redirectRepository(), new Request(['trash' => 1]))->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $crowdfunding);

        $this->assertSame([$crowdfunding], $removed);
        $this->assertSame('/crowdfunding/sauver-les-chats', $persisted[0]->getFromPath());
        $this->assertTrue($persisted[0]->isGone());
        $this->assertSame(1, $flushed);
        $this->assertSame([], $this->request->getSession()->getFlashBag()->peek('success'));
    }

    // A replayed "Move to the recycle bin" on a campaign already there removes nothing: only the bin removes for good
    public function testDeletingATrashedCampaignOutsideTheBinRemovesNothing(): void
    {
        $crowdfunding = new Crowdfunding()->setSlug('sauver-les-chats')->setIsDeleted(true);
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $this->createController($this->redirectRepository())->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $crowdfunding);

        $this->assertTrue($crowdfunding->isDeleted());
        $this->assertSame([], $removed);
        $this->assertSame([], $persisted);
        $this->assertSame(0, $flushed);
    }

    // A stale bin selection holding a campaign restored meanwhile leaves it on the site rather than trashing it again
    public function testARestoredCampaignIsLeftAloneByTheBin(): void
    {
        $crowdfunding = new Crowdfunding()->setSlug('sauver-les-chats');
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $this->createController($this->redirectRepository(), new Request(['trash' => 1]))->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $crowdfunding);

        $this->assertFalse($crowdfunding->isDeleted());
        $this->assertSame([], $removed);
        $this->assertSame(0, $flushed);
    }

    // Removing for good is the admin's bar, stricter than the editor's the screen is opened with: an editor's delete in the bin, EasyAdmin's single one included, removes nothing
    public function testAnEditorCannotRemoveACampaignForGood(): void
    {
        $crowdfunding = new Crowdfunding()->setSlug('sauver-les-chats')->setIsDeleted(true);
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $controller = $this->createController($this->redirectRepository(), new Request(['trash' => 1]));
        $controller->setContainer($this->container('expected', new RequestStack([$this->request]), false));

        try {
            $controller->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $crowdfunding);
            $this->fail('An editor removed a campaign for good');
        } catch (AccessDeniedException) {
            $this->assertSame([], $removed);
            $this->assertSame(0, $flushed);
        }
    }

    // Refused before any row by TrashBatchDeleteTrait, so a selection is never half removed
    public function testAnEditorsBatchInTheBinIsRefusedBeforeAnyRow(): void
    {
        $request = new Request(['trash' => 1]);
        $controller = $this->createController($this->redirectRepository(), $request);
        $controller->setContainer($this->container('expected', new RequestStack([$this->request]), false));

        $this->expectException(AccessDeniedException::class);

        $controller->batchDelete(
            AdminContext::forTesting(RequestContext::forTesting($request)),
            new BatchActionDto(Action::BATCH_DELETE, [1, 2], Crowdfunding::class, 'token'),
        );
    }

    // The batch "Delete" moves to the bin for the editor from the list, and removes for good for the admin alone from the bin
    public function testTheBatchDeleteSwitchesWithTheBin(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $key): string => 'site-role-admin' === $key ? 'ROLE_ADMIN' : 'ROLE_EDITOR');
        $contentLocaleScreen = new ContentLocaleScreen(new RequestStack(), $this->createStub(AdminUrlGeneratorInterface::class), new SiteLocales(['fr', 'en'], 'fr'));
        $batchDelete = function (?Request $request) use ($configService, $contentLocaleScreen): array {
            $actions = $this->createController(request: $request, configService: $configService, contentLocaleScreen: $contentLocaleScreen)->configureActions(
                Actions::new()
                    ->add(Crud::PAGE_INDEX, Action::EDIT)
                    ->add(Crud::PAGE_INDEX, Action::DELETE)
                    ->add(Crud::PAGE_INDEX, Action::BATCH_DELETE)
            )->getAsDto(null);

            return [$actions->getAction(Crud::PAGE_INDEX, Action::BATCH_DELETE)->getLabel()->getMessage(), $actions->getActionPermissions()[Action::BATCH_DELETE]];
        };

        $this->assertSame(['action.move_to_trash', 'ROLE_EDITOR'], $batchDelete(null));
        $this->assertSame(['action.delete_permanently', 'ROLE_ADMIN'], $batchDelete(new Request(['trash' => 1])));
    }

    // The bin says it is the bin rather than printing the campaigns' label over both views
    public function testTheRecycleBinIsTitledAsSuch(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('ROLE_EDITOR');
        $title = static fn (CrowdfundingCrudController $controller): string => $controller
            ->configureCrud(Crud::new())->getAsDto()->getCustomPageTitle(Crud::PAGE_INDEX)->getMessage();

        $this->assertSame('action.trash', $title($this->createController(request: new Request(['trash' => 1]), configService: $configService)));
        $this->assertSame('label.crowdfundings', $title($this->createController(configService: $configService)));
    }

    // Anything else on that screen is deleted the way EasyAdmin deletes it, the recycle bin being the campaign's own
    public function testAnythingButACampaignIsDeletedAsUsual(): void
    {
        $persisted = [];
        $removed = [];
        $flushed = 0;
        $other = new \stdClass();

        $this->createController()->deleteEntity($this->recordingEntityManager($persisted, $removed, $flushed), $other);

        $this->assertSame([$other], $removed);
    }

    // The 410 the recycle bin served would fall back to a plain 404 once the row is gone - a "gone" Redirect keeps answering it for good
    public function testDeletingACampaignForGoodLeavesA410AtItsUrl(): void
    {
        $persisted = [];
        $removed = [];
        $flushed = 0;

        $this->invokeGoneRedirect($this->createController(), $this->recordingEntityManager($persisted, $removed, $flushed), 'sauver-les-chats');

        $this->assertCount(1, $persisted);
        $this->assertSame('/crowdfunding/sauver-les-chats', $persisted[0]->getFromPath());
        $this->assertTrue($persisted[0]->isGone());
        $this->assertNull($persisted[0]->getToUrl());
    }

    // A redirect an admin set up towards that campaign would otherwise dangle - what it led to is just as removed
    public function testTheRedirectsPointingAtTheCampaignBecomeGoneRows(): void
    {
        $persisted = [];
        $removed = [];
        $flushed = 0;
        $dangling = new Redirect()->setFromPath('/chats')->setToUrl('/crowdfunding/sauver-les-chats');

        $controller = $this->createController($this->redirectRepository([], ['/crowdfunding/sauver-les-chats' => [$dangling]]));
        $this->invokeGoneRedirect($controller, $this->recordingEntityManager($persisted, $removed, $flushed), 'sauver-les-chats');

        $this->assertTrue($dangling->isGone());
        $this->assertNull($dangling->getToUrl());
    }

    // A path an admin already covered says more than a dead end, so it is left alone
    public function testAPathAlreadyRedirectedKeepsItsOwnTarget(): void
    {
        $persisted = [];
        $removed = [];
        $flushed = 0;
        $existing = new Redirect()->setFromPath('/crowdfunding/sauver-les-chats')->setToUrl('/crowdfunding/sauver-les-chatons');

        $controller = $this->createController($this->redirectRepository(['/crowdfunding/sauver-les-chats' => $existing]));
        $this->invokeGoneRedirect($controller, $this->recordingEntityManager($persisted, $removed, $flushed), 'sauver-les-chats');

        $this->assertSame([], $persisted);
        $this->assertFalse($existing->isGone());
        $this->assertSame('/crowdfunding/sauver-les-chatons', $existing->getToUrl());
    }

    // The one flag the whole screen reads, from the fields to the query: the recycle bin is a view of the index rather than a screen of its own
    public function testTheRecycleBinIsReadOffTheQueryString(): void
    {
        $this->assertTrue($this->isTrash($this->createController(request: new Request(['trash' => 1]))));
        $this->assertFalse($this->isTrash($this->createController(request: new Request())));
    }

    // Both trash actions are reached by a GET carrying its token: without a valid one, nothing is acted on
    public function testATrashActionIsRefusedWithoutAValidCsrfToken(): void
    {
        $crowdfunding = new Crowdfunding()->setIsDeleted(true);
        $controller = $this->createController(
            request: new Request(['entityId' => 12, 'token' => 'forged']),
            crowdfundingRepository: $this->crowdfundingRepository([12 => $crowdfunding]),
            validToken: 'expected',
        );

        $this->assertNull($this->trashedCampaign($controller));
    }

    // The two actions belong to the recycle bin: a campaign that is not in it is not theirs to act on, whatever the url says
    public function testATrashActionRefusesACampaignThatIsNotInTheBin(): void
    {
        $controller = $this->createController(
            request: new Request(['entityId' => 12, 'token' => 'expected']),
            crowdfundingRepository: $this->crowdfundingRepository([12 => new Crowdfunding()]),
            validToken: 'expected',
        );

        $this->assertNull($this->trashedCampaign($controller));
    }

    // The row the action was clicked on, once the role, the token and the recycle bin have all been read
    public function testATrashActionActsOnACampaignSittingInTheBin(): void
    {
        $crowdfunding = new Crowdfunding()->setIsDeleted(true);
        $controller = $this->createController(
            request: new Request(['entityId' => 12, 'token' => 'expected']),
            crowdfundingRepository: $this->crowdfundingRepository([12 => $crowdfunding]),
            validToken: 'expected',
        );

        $this->assertSame($crowdfunding, $this->trashedCampaign($controller));
    }

    private function isTrash(CrowdfundingCrudController $controller): bool
    {
        return new \ReflectionMethod(CrowdfundingCrudController::class, 'isTrash')->invoke($controller);
    }

    private function trashedCampaign(CrowdfundingCrudController $controller): ?Crowdfunding
    {
        return new \ReflectionMethod(CrowdfundingCrudController::class, 'trashedCampaign')
            ->invokeArgs($controller, [
                $this->request,
                $this->crowdfundingRepositoryOfController,
                CrowdfundingCrudController::RESTORE_CSRF_TOKEN,
            ]);
    }

    private function crowdfundingRepository(array $byId): CrowdfundingRepository
    {
        $repository = $this->createStub(CrowdfundingRepository::class);
        $repository->method('find')->willReturnCallback(static fn (mixed $id): ?Crowdfunding => $byId[$id] ?? null);

        return $repository;
    }

    private function invokeGoneRedirect(CrowdfundingCrudController $controller, EntityManagerInterface $entityManager, string $slug): void
    {
        $trash = new \ReflectionProperty(CrowdfundingCrudController::class, 'crowdfundingTrash')->getValue($controller);
        new \ReflectionMethod(CrowdfundingTrash::class, 'writeGoneRedirect')
            ->invokeArgs($trash, [$entityManager, new Crowdfunding()->setSlug($slug)]);
    }

    // A counterpart someone has paid for is put back rather than deleted: $counterparts carries "orphanRemoval", so its removal would reach the database as a DELETE that the contributors' own rows refuse
    public function testASubscribedCounterpartRemovedFromTheFormIsPutBack(): void
    {
        $subscribed = new CrowdfundingCounterpart()->setTitle('Le livre dédicacé');
        $this->subscribe($subscribed);
        $free = new CrowdfundingCounterpart()->setTitle('Le marque-page');

        $crowdfunding = $this->campaignWithCounterpartsRemoved($subscribed, $free);
        $this->updateEntity($crowdfunding);

        $this->assertSame(['Le livre dédicacé'], array_values(array_map(
            static fn (CrowdfundingCounterpart $counterpart): ?string => $counterpart->getTitle(),
            $crowdfunding->getCounterparts()->toArray()
        )));
        // Back in the collection is not enough: the removal nulled the owning side, and the save would write that null back rather than the campaign
        $this->assertSame($crowdfunding, $subscribed->getCrowdfunding());
    }

    // The one nobody subscribed to goes, which is what the editor asked for - the guard puts back what would fail, not everything
    public function testACounterpartNobodySubscribedToIsRemovedAsAsked(): void
    {
        $free = new CrowdfundingCounterpart()->setTitle('Le marque-page');

        $crowdfunding = $this->campaignWithCounterpartsRemoved($free);
        $this->updateEntity($crowdfunding);

        $this->assertCount(0, $crowdfunding->getCounterparts());
    }

    // A campaign built out of the ORM carries a plain ArrayCollection, which has no removal to read - the save goes through untouched rather than on an error
    public function testACampaignOutsideTheOrmIsSavedUntouched(): void
    {
        $crowdfunding = new Crowdfunding();

        $this->updateEntity($crowdfunding);

        $this->assertCount(0, $crowdfunding->getCounterparts());
    }

    // The url names the campaign the code leads to: with an entityId pointing at nothing - a campaign deleted since the screen was drawn - the slug would be read off a null
    public function testTheQrCodeOfACampaignThatIsNotThereAnswersNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->createController()->qrcode($this->adminContext(null), new QrCodeGenerator(new TagAwareAdapter(new ArrayAdapter())));
    }

    // The code itself is drawn off the site's own address, not off the request's host
    public function testTheQrCodeIsDrawnForACampaignThatIsThere(): void
    {
        $response = $this->createController()->qrcode($this->adminContext(new Crowdfunding()->setSlug('sauver-les-chats')), new QrCodeGenerator(new TagAwareAdapter(new ArrayAdapter())));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringStartsWith('image/', (string) $response->headers->get('Content-Type'));
    }

    // The context EasyAdmin hands the action, holding the campaign the url named - or nothing, which is the case above. Built through the framework's own testing factory, AdminContext being final
    private function adminContext(?Crowdfunding $crowdfunding): AdminContext
    {
        $entityDto = new EntityDto(Crowdfunding::class, new ClassMetadata(Crowdfunding::class), null, $crowdfunding);

        return AdminContext::forTesting(crudContext: CrudContext::forTesting(entityDto: $entityDto));
    }

    // A draw refuses nothing on its own - it cascades its removal to its tickets - so the guard is what keeps a sold ticket and the winner drawn on it
    public function testADrawnLotteryRemovedFromTheFormIsPutBack(): void
    {
        $drawn = new Lottery()->setIdentifier('0123456789abc');
        $drawn->addTicket(new LotteryTicket());

        $crowdfunding = $this->campaignWithLotteriesRemoved($drawn);
        $this->updateEntity($crowdfunding);

        $this->assertCount(1, $crowdfunding->getLotteries());
        $this->assertSame($crowdfunding, $drawn->getCrowdfunding());
    }

    // What is kept is named in a flash EasyAdmin prints raw, so a title holding markup is escaped
    public function testTheNamesKeptAreEscapedInTheirFlash(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => implode('', $parameters));
        $controller = $this->createController(translator: $translator);

        new \ReflectionMethod(CrowdfundingCrudController::class, 'flashKept')->invoke($controller, 'text.kept', '%items%', ['<b>item-1</b>']);

        $this->assertSame(['&lt;b&gt;item-1&lt;/b&gt;'], $this->request->getSession()->getFlashBag()->peek('danger'));
    }

    // A draw nobody bought a ticket on goes, which is what the editor asked for
    public function testALotteryWithoutATicketIsRemovedAsAsked(): void
    {
        $crowdfunding = $this->campaignWithLotteriesRemoved(new Lottery()->setIdentifier('0123456789abc'));
        $this->updateEntity($crowdfunding);

        $this->assertCount(0, $crowdfunding->getLotteries());
    }

    // The campaign as the form hands it over, its draws loaded from the database then taken off the collection
    private function campaignWithLotteriesRemoved(Lottery ...$removed): Crowdfunding
    {
        $crowdfunding = new Crowdfunding();

        new \ReflectionProperty(Crowdfunding::class, 'lotteries')->setValue($crowdfunding, $this->emptiedSnapshot($removed));

        return $crowdfunding;
    }

    // The campaign as the form hands it over: its counterparts loaded from the database, then taken off the collection
    private function campaignWithCounterpartsRemoved(CrowdfundingCounterpart ...$removed): Crowdfunding
    {
        $crowdfunding = new Crowdfunding();

        new \ReflectionProperty(Crowdfunding::class, 'counterparts')->setValue($crowdfunding, $this->emptiedSnapshot($removed));

        return $crowdfunding;
    }

    // A collection the ORM loaded and the form then emptied: the snapshot is what getDeleteDiff() reads the removals from
    private function emptiedSnapshot(array $entries): PersistentCollection
    {
        $collection = new PersistentCollection(null, null, new ArrayCollection($entries));
        $collection->setInitialized(true);
        $collection->takeSnapshot();

        foreach ($entries as $entry) {
            $collection->removeElement($entry);
        }

        return $collection;
    }

    // The inverse side carries no adder of its own, the rows being written from the contributor
    private function subscribe(CrowdfundingCounterpart $counterpart): void
    {
        $relation = new CrowdfundingContributorCounterpart()->setContributor(new CrowdfundingContributor())->setCounterpart($counterpart);

        new \ReflectionProperty(CrowdfundingCounterpart::class, 'contributorCounterparts')->setValue($counterpart, new ArrayCollection([$relation]));
    }

    private function updateEntity(Crowdfunding $crowdfunding): void
    {
        $this->createController()->updateEntity($this->createStub(EntityManagerInterface::class), $crowdfunding);
    }

    // The language screen opens straight from the list, as a product's and a page's do - named "translate", the class EasyAdmin renders and the guided project points at, behind the editor's own role
    public function testTheListOpensTheLanguageScreen(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $key): string => 'site-role-admin' === $key ? 'ROLE_ADMIN' : 'ROLE_EDITOR');

        // A real one: the action it builds is EasyAdmin's final Action, which no double can hand back
        $contentLocaleScreen = new ContentLocaleScreen(new RequestStack(), $this->createStub(AdminUrlGeneratorInterface::class), new SiteLocales(['fr', 'en'], 'fr'));

        // A real EasyAdmin runtime pre-populates the default actions, which update() and reorder() assume
        $actions = $this->createController(configService: $configService, contentLocaleScreen: $contentLocaleScreen)->configureActions(
            Actions::new()
                ->add(Crud::PAGE_INDEX, Action::EDIT)
                ->add(Crud::PAGE_INDEX, Action::DELETE)
        )->getAsDto(Crud::PAGE_INDEX);

        $this->assertNotNull($actions->getAction(Crud::PAGE_INDEX, 'translate'));
        $this->assertSame('ROLE_EDITOR', $actions->getActionPermissions()['translate']);
    }

    // Language screen offers only the three campaign texts and collections with texts, never goals, dates or slugs
    public function testTheLanguageScreenOffersTheTextsAlone(): void
    {
        $crowdfundingTranslator = $this->createStub(CrowdfundingTranslator::class);
        $crowdfundingTranslator->method('promptValues')->willReturn(['title' => '[Le toit]', 'description' => null, 'authorPresentation' => null]);

        $fields = new \ReflectionMethod(CrowdfundingCrudController::class, 'translationFields')
            ->invoke($this->createController(crowdfundingTranslator: $crowdfundingTranslator), new Crowdfunding(), 'en');

        $byProperty = [];
        foreach ($fields as $field) {
            $byProperty[$field->getAsDto()->getProperty()] = $field->getAsDto();
        }

        foreach (['title', 'description', 'authorPresentation', 'counterparts', 'news', 'lotteries'] as $property) {
            $this->assertArrayHasKey($property, $byProperty);
        }
        $this->assertArrayNotHasKey('amountGoal', $byProperty);
        $this->assertArrayNotHasKey('slug', $byProperty);
        $this->assertSame('[Le toit]', $byProperty['title']->getFormTypeOption('data'));
        $this->assertFalse($byProperty['title']->getFormTypeOption('mapped'));
    }

    private ?Request $request = null;

    private ?CrowdfundingRepository $crowdfundingRepositoryOfController = null;

    // The screens are drawn by the bundle's own templates: losing one of these overrides costs the language tabs or the suggested names, with nothing else failing
    public function testTheThreeScreensAreDrawnByTheBundlesTemplates(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('ROLE_EDITOR');

        $templates = $this->createController(configService: $configService)->configureCrud(Crud::new())->getAsDto()->getOverriddenTemplates();

        $this->assertSame('@c975LCrowdfunding/management/crowdfunding_crud_new.html.twig', $templates['crud/new'] ?? null);
        $this->assertSame('@c975LCrowdfunding/management/crowdfunding_crud_edit.html.twig', $templates['crud/edit'] ?? null);
        $this->assertSame('@c975LCrowdfunding/management/crowdfunding_crud_index.html.twig', $templates['crud/index'] ?? null);
    }

    private function createController(
        ?RedirectRepository $redirectRepository = null,
        ?Request $request = null,
        ?CrowdfundingRepository $crowdfundingRepository = null,
        string $validToken = 'expected',
        ?ConfigServiceInterface $configService = null,
        ?ContentLocaleScreen $contentLocaleScreen = null,
        ?CrowdfundingTranslator $crowdfundingTranslator = null,
        ?TranslatorInterface $translator = null,
    ): CrowdfundingCrudController {
        $this->request = $request ?? new Request();
        // A flash goes on the session, which a bare request does not carry
        $this->request->setSession(new Session(new MockArraySessionStorage()));
        $this->crowdfundingRepositoryOfController = $crowdfundingRepository ?? $this->createStub(CrowdfundingRepository::class);

        $requestStack = new RequestStack([$this->request]);

        // The collaborators a test hands over, laid over the doubles every other test is content with - read off an array rather than a "??" each, which lizard counts as two branches apiece
        $collaborators = [
            'redirectRepository' => $this->createStub(RedirectRepository::class),
            'configService' => $this->createStub(ConfigServiceInterface::class),
            'contentLocaleScreen' => $this->createStub(ContentLocaleScreen::class),
            'crowdfundingTranslator' => $this->createStub(CrowdfundingTranslator::class),
            'translator' => $this->createStub(TranslatorInterface::class),
            ...array_filter(compact('redirectRepository', 'configService', 'contentLocaleScreen', 'crowdfundingTranslator', 'translator')),
        ];

        $controller = new CrowdfundingCrudController(
            $this->createStub(BlockMoveRowAttrBuilder::class),
            $collaborators['configService'],
            $collaborators['translator'],
            $this->createStub(AdminUrlGeneratorInterface::class),
            $this->createStub(CsrfTokenManagerInterface::class),
            $requestStack,
            new CrowdfundingTrash($collaborators['redirectRepository']),
            $collaborators['contentLocaleScreen'],
            $collaborators['crowdfundingTranslator'],
        );
        $controller->setContainer($this->container($validToken, $requestStack));

        return $controller;
    }

    // The services AbstractController reaches for: the role is granted, the token is the one the action was linked with, and the stack is what addFlash() puts its message on
    private function container(string $validToken, RequestStack $requestStack, bool $granted = true): ContainerInterface
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($granted);

        $csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $validToken === $token->getValue());

        $services = [
            'security.authorization_checker' => $authorizationChecker,
            'security.csrf.token_manager' => $csrfTokenManager,
            'request_stack' => $requestStack,
        ];

        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
        $container->method('get')->willReturnCallback(static fn (string $id): ?object => $services[$id] ?? null);

        return $container;
    }

    private function redirectRepository(array $byFromPath = [], array $byToUrl = []): RedirectRepository
    {
        $repository = $this->createStub(RedirectRepository::class);
        $repository->method('findOneByFromPath')->willReturnCallback(static fn (string $path): ?Redirect => $byFromPath[$path] ?? null);
        $repository->method('findByToUrl')->willReturnCallback(static fn (string $url): array => $byToUrl[$url] ?? []);

        return $repository;
    }

    // The entity manager as the controller uses it, keeping what each call was handed
    private function recordingEntityManager(array &$persisted, array &$removed, int &$flushed): EntityManagerInterface
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $entityManager->method('remove')->willReturnCallback(static function (object $entity) use (&$removed): void {
            $removed[] = $entity;
        });
        $entityManager->method('flush')->willReturnCallback(static function () use (&$flushed): void {
            ++$flushed;
        });

        return $entityManager;
    }

    // Shared social column (SocialStatusCrudTrait), highlighted by the publication parcours, omitted from trash
    public function testTheSocialColumnIsOnTheCampaignsOutsideTheTrash(): void
    {
        $fields = static function (array $query): array {
            $controller = new \ReflectionClass(CrowdfundingCrudController::class)->newInstanceWithoutConstructor();
            foreach (['socialStatuses' => self::createStub(SocialContentStatusProviderInterface::class), 'requestStack' => new RequestStack([new Request($query)])] as $property => $value) {
                new \ReflectionProperty(CrowdfundingCrudController::class, $property)->setValue($controller, $value);
            }

            return new \ReflectionMethod(CrowdfundingCrudController::class, 'socialStatusFields')->invoke($controller);
        };

        $columns = $fields([]);
        $this->assertCount(1, $columns);
        $this->assertSame('label.crowdfunding_social', $columns[0]->getAsDto()->getLabel()->getMessage());
        $this->assertSame('crowdfunding', $columns[0]->getAsDto()->getLabel()->getDomain());
        $this->assertStringContainsString('crowdfunding-social', $columns[0]->getAsDto()->getCssClass());
        $this->assertSame([], $fields(['trash' => '1']));
    }

    // A confirmation names the row it acts on, resolved row by row, and a row saved without a title by its id
    public function testTheTrashConfirmationNamesTheCampaign(): void
    {
        $confirmation = new \ReflectionMethod(CrowdfundingCrudController::class, 'titledConfirmation')->invoke(null, 'confirm.move_to_trash');
        $untitled = new Crowdfunding()->setTitle('');
        new \ReflectionProperty(Crowdfunding::class, 'id')->setValue($untitled, 7);

        $this->assertSame(['%title%' => 'item-1'], $confirmation(new Crowdfunding()->setTitle('item-1'))->getParameters());
        $this->assertSame(['%title%' => 'item-2'], $confirmation(new Crowdfunding()->setTitle('item-2'))->getParameters());
        $this->assertSame(['%title%' => '#7'], $confirmation($untitled)->getParameters());
        $this->assertSame('confirm.move_to_trash', $confirmation($untitled)->getMessage());
        $this->assertSame('crowdfunding', $confirmation($untitled)->getDomain());
    }
}
