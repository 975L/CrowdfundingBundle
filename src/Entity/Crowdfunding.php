<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Entity;

use c975L\CrowdfundingBundle\Repository\CrowdfundingRepository;
use c975L\UiBundle\Contract\HasBlocksInterface;
use c975L\UiBundle\Contract\TranslatedRowInterface;
use c975L\UiBundle\Contract\TrashableInterface;
use c975L\UiBundle\Entity\Block;
use c975L\UiBundle\Entity\Trait\CreationTrait;
use c975L\UiBundle\Entity\Trait\HasBlocksTrait;
use c975L\UiBundle\Entity\Trait\ModificationTrait;
use c975L\UiBundle\Entity\Trait\TrashableTrait;
use c975L\UiBundle\Entity\Trait\UserTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CrowdfundingRepository::class)]
#[ORM\Table(name: 'crowdfunding_crowdfunding')]
#[UniqueEntity('slug')]
class Crowdfunding implements HasBlocksInterface, TrashableInterface, \Stringable, TranslatedRowInterface
{
    use HasBlocksTrait;
    use TrashableTrait;
    use UserTrait;
    use CreationTrait;
    use ModificationTrait;

    private string $type = 'crowdfunding';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // What an admin composes the rest of the campaign page with, on top of the fields above - the same kinds every other page of the site is built from
    #[ORM\ManyToMany(targetEntity: Block::class, cascade: ['persist', 'remove'])]
    #[ORM\JoinTable(name: 'crowdfunding_crowdfunding_block')]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $blocks;

    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100)]
    private ?string $title = null;

    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100)]
    private ?string $slug = null;

    #[ORM\Column(length: 50)]
    #[Assert\Length(max: 50)]
    private ?string $authorName = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $authorPresentation = null;

    // Printed as the href of a link leaving the site: only an absolute web address makes sense
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Url(protocols: ['http', 'https'])]
    #[Assert\Length(max: 100)]
    private ?string $authorWebsite = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $description = null;

    #[ORM\Column]
    private ?int $amountGoal = null;

    #[ORM\Column(nullable: true)]
    private ?int $amountAchieved = null;

    #[ORM\Column(length: 3)]
    #[Assert\Length(max: 3)]
    private ?string $currency = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $useFor = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $beginDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endDate = null;

    #[ORM\Column(nullable: true)]
    private ?int $position = null;

    // id breaks position ties; "orphanRemoval" since the nullable join column would leave removed media behind
    #[ORM\OneToMany(targetEntity: CrowdfundingMedia::class, mappedBy: 'crowdfunding', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $medias;

    // Cascade lets a funded campaign be deleted for good; EXTRA_LAZY keeps the printed count a COUNT query
    #[ORM\OneToMany(targetEntity: CrowdfundingContributor::class, mappedBy: 'crowdfunding', cascade: ['remove'], fetch: 'EXTRA_LAZY')]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $contributors;

    // "persist" and "orphanRemoval" so back-office news are written and deleted ones do not linger
    #[ORM\OneToMany(targetEntity: CrowdfundingNews::class, mappedBy: 'crowdfunding', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['publishedDate' => \SortDirection::Descending, 'id' => \SortDirection::Descending])]
    private Collection $news;

    // "orphanRemoval", with CrowdfundingCrudController::updateEntity() refusing removal of subscribed counterparts
    #[ORM\OneToMany(targetEntity: CrowdfundingCounterpart::class, mappedBy: 'crowdfunding', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['price' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    #[Assert\Valid]
    private Collection $counterparts;

    // "orphanRemoval" like $medias, and for the same file left behind. Valid: a row of a collection is validated only when the campaign looks inside it, or the constraints on its $videoUrl never run
    #[ORM\OneToMany(targetEntity: CrowdfundingVideo::class, mappedBy: 'crowdfunding', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $videos;

    // "orphanRemoval" like the collections above - a lottery cascades to its own prizes, tickets and videos, so nothing of it is left pointing at a row that is gone
    #[ORM\OneToMany(targetEntity: Lottery::class, mappedBy: 'crowdfunding', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $lotteries;

    // Hidden campaigns are absent from listing, sitemap and basket (404); column defaults false, property true
    #[ORM\Column(options: ['default' => false])]
    private bool $hidden = true;

    public function __construct()
    {
        $this->blocks = new ArrayCollection();
        $this->medias = new ArrayCollection();
        $this->videos = new ArrayCollection();
        $this->contributors = new ArrayCollection();
        $this->news = new ArrayCollection();
        $this->counterparts = new ArrayCollection();
        $this->lotteries = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    // Trashing a campaign hides it too, the two never disagreeing: a row of the recycle bin is out of the listing whatever its own switch said before
    #[\Override]
    public function setIsDeleted(bool $isDeleted): static
    {
        $this->isDeleted = $isDeleted;

        if ($isDeleted) {
            $this->hidden = true;
        }

        return $this;
    }

    // Translated text laid over the row's texts for rendering only, unmapped so it is never written back
    /** @var array<string, string|null>|null */
    private ?array $translated = null;

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->translated['title'] ?? $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getAuthorName(): ?string
    {
        return $this->authorName;
    }

    public function setAuthorName(string $authorName): static
    {
        $this->authorName = $authorName;

        return $this;
    }

    public function getAuthorPresentation(): ?string
    {
        return $this->translated['authorPresentation'] ?? $this->authorPresentation;
    }

    public function setAuthorPresentation(string $authorPresentation): static
    {
        $this->authorPresentation = $authorPresentation;

        return $this;
    }

    public function getAuthorWebsite(): ?string
    {
        return $this->authorWebsite;
    }

    public function setAuthorWebsite(?string $authorWebsite): static
    {
        $this->authorWebsite = $authorWebsite;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->translated['description'] ?? $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getAmountGoal(): ?int
    {
        return $this->amountGoal;
    }

    public function setAmountGoal(int $amountGoal): static
    {
        $this->amountGoal = $amountGoal;

        return $this;
    }

    public function getAmountAchieved(): ?int
    {
        return $this->amountAchieved;
    }

    public function setAmountAchieved(?int $amountAchieved): static
    {
        $this->amountAchieved = $amountAchieved;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getUseFor(): ?string
    {
        return $this->useFor;
    }

    public function setUseFor(string $useFor): static
    {
        $this->useFor = $useFor;

        return $this;
    }

    public function getBeginDate(): ?\DateTimeImmutable
    {
        return $this->beginDate;
    }

    public function setBeginDate(?\DateTimeInterface $beginDate): static
    {
        $this->beginDate = null === $beginDate ? null : \DateTimeImmutable::createFromInterface($beginDate);

        return $this;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeInterface $endDate): static
    {
        $this->endDate = null === $endDate ? null : \DateTimeImmutable::createFromInterface($endDate);

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(?int $position): self
    {
        $this->position = $position ?? 0;

        return $this;
    }

    public function getMedias(): Collection
    {
        return $this->medias;
    }

    public function addMedia(CrowdfundingMedia $media): static
    {
        if (!$this->medias->contains($media)) {
            $this->medias->add($media);
            $media->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeMedia(CrowdfundingMedia $media): static
    {
        if ($this->medias->removeElement($media)) {
            // set the owning side to null (unless already changed)
            if ($media->getCrowdfunding() === $this) {
                $media->setCrowdfunding(null);
            }
        }

        return $this;
    }

    // Cover for listing cards and shares, shown whole and never cropped, unlike the full-bleed opening image
    /** @return Collection<int, CrowdfundingMedia> */
    public function getCovers(): Collection
    {
        return $this->mediasOfKind(CrowdfundingMedia::KIND_COVER);
    }

    public function addCover(CrowdfundingMedia $media): static
    {
        $media->setKind(CrowdfundingMedia::KIND_COVER);

        return $this->addMedia($media);
    }

    public function removeCover(CrowdfundingMedia $media): static
    {
        return $this->removeMedia($media);
    }

    // Opening image on its own field, so slider plates cannot replace it; a campaign without cover falls back on it
    /** @return Collection<int, CrowdfundingMedia> */
    public function getHeroes(): Collection
    {
        return $this->mediasOfKind(CrowdfundingMedia::KIND_HERO);
    }

    public function addHero(CrowdfundingMedia $media): static
    {
        $media->setKind(CrowdfundingMedia::KIND_HERO);

        return $this->addMedia($media);
    }

    public function removeHero(CrowdfundingMedia $media): static
    {
        return $this->removeMedia($media);
    }

    // What the campaign's slider runs through. A file has one use: an image wanted both as the cover and in the slider is uploaded on each of the two fields, rather than one row being read twice
    /** @return Collection<int, CrowdfundingMedia> */
    public function getSlides(): Collection
    {
        return $this->mediasOfKind(CrowdfundingMedia::KIND_SLIDE);
    }

    public function addSlide(CrowdfundingMedia $media): static
    {
        $media->setKind(CrowdfundingMedia::KIND_SLIDE);

        return $this->addMedia($media);
    }

    public function removeSlide(CrowdfundingMedia $media): static
    {
        return $this->removeMedia($media);
    }

    // The campaign's own files of one kind, in the order they were sorted in
    /** @return Collection<int, CrowdfundingMedia> */
    public function mediasOfKind(string $kind): Collection
    {
        return $this->medias->filter(static fn (CrowdfundingMedia $media): bool => $kind === $media->getKind());
    }

    public function getContributors(): Collection
    {
        return $this->contributors;
    }

    public function addContributor(CrowdfundingContributor $contributor): static
    {
        if (!$this->contributors->contains($contributor)) {
            $this->contributors->add($contributor);
            $contributor->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeContributor(CrowdfundingContributor $contributor): static
    {
        if ($this->contributors->removeElement($contributor)) {
            // set the owning side to null (unless already changed)
            if ($contributor->getCrowdfunding() === $this) {
                $contributor->setCrowdfunding(null);
            }
        }

        return $this;
    }

    public function getNews(): Collection
    {
        return $this->news;
    }

    public function addNews(CrowdfundingNews $news): static
    {
        if (!$this->news->contains($news)) {
            $this->news->add($news);
            $news->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeNews(CrowdfundingNews $news): static
    {
        if ($this->news->removeElement($news)) {
            // set the owning side to null (unless already changed)
            if ($news->getCrowdfunding() === $this) {
                $news->setCrowdfunding(null);
            }
        }

        return $this;
    }

    public function getCounterparts(): Collection
    {
        return $this->counterparts;
    }

    public function addCounterpart(CrowdfundingCounterpart $counterpart): static
    {
        if (!$this->counterparts->contains($counterpart)) {
            $this->counterparts->add($counterpart);
            $counterpart->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeCounterpart(CrowdfundingCounterpart $counterpart): static
    {
        if ($this->counterparts->removeElement($counterpart)) {
            // set the owning side to null (unless already changed)
            if ($counterpart->getCrowdfunding() === $this) {
                $counterpart->setCrowdfunding(null);
            }
        }

        return $this;
    }

    public function getVideos(): Collection
    {
        return $this->videos;
    }

    public function addVideo(CrowdfundingVideo $video): static
    {
        if (!$this->videos->contains($video)) {
            $this->videos->add($video);
            $video->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeVideo(CrowdfundingVideo $video): static
    {
        if ($this->videos->removeElement($video)) {
            // set the owning side to null (unless already changed)
            if ($video->getCrowdfunding() === $this) {
                $video->setCrowdfunding(null);
            }
        }

        return $this;
    }

    public function getLotteries(): Collection
    {
        return $this->lotteries;
    }

    public function addLottery(Lottery $lottery): static
    {
        if (!$this->lotteries->contains($lottery)) {
            $this->lotteries->add($lottery);
            $lottery->setCrowdfunding($this);
        }

        return $this;
    }

    public function removeLottery(Lottery $lottery): static
    {
        if ($this->lotteries->removeElement($lottery)) {
            // set the owning side to null (unless already changed)
            if ($lottery->getCrowdfunding() === $this) {
                $lottery->setCrowdfunding(null);
            }
        }

        return $this;
    }

    // Applies translated texts for the current render only; only CrowdfundingTranslator calls it, on the front
    /** @param array<string, string|null> $values field => value */
    public function setTranslated(array $values): void
    {
        $this->translated = $values;
    }

    // The row's own text, whatever the language, offered for translation and telling untouched fields apart
    public function getUntranslated(string $field): ?string
    {
        return match ($field) {
            'title' => $this->title,
            'description' => $this->description,
            'authorPresentation' => $this->authorPresentation,
            default => null,
        };
    }
}
