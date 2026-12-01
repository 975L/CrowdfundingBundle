<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Entity;

use c975L\CrowdfundingBundle\Entity\Traits\UserTrait;
use c975L\CrowdfundingBundle\Repository\LotteryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LotteryRepository::class)]
#[ORM\Table(name: 'crowdfunding_lottery')]
class Lottery
{
    use UserTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Crowdfunding::class, inversedBy: 'lotteries', cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: true)]
    private ?Crowdfunding $crowdfunding = null;

    #[ORM\Column(length: 13, unique: true)]
    #[Assert\Length(max: 13)]
    private ?string $identifier = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $drawDate = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    // A prize taken off the lottery is deleted, its column refusing a row without a lottery
    #[ORM\OneToMany(targetEntity: LotteryPrize::class, mappedBy: 'lottery', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['rank' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    #[Assert\Valid]
    private Collection $prizes;

    #[ORM\OneToMany(targetEntity: LotteryTicket::class, mappedBy: 'lottery', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['number' => \SortDirection::Ascending])]
    private Collection $tickets;

    #[ORM\OneToMany(targetEntity: LotteryVideo::class, mappedBy: 'lottery', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $videos;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $creation = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $modification = null;

    public function __construct()
    {
        $this->prizes = new ArrayCollection();
        $this->tickets = new ArrayCollection();
        $this->videos = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifier(): ?string
    {
        return $this->identifier;
    }

    public function setIdentifier(?string $identifier): self
    {
        $this->identifier = $identifier;

        return $this;
    }

    public function getCrowdfunding(): ?Crowdfunding
    {
        return $this->crowdfunding;
    }

    public function setCrowdfunding(?Crowdfunding $crowdfunding): static
    {
        $this->crowdfunding = $crowdfunding;

        return $this;
    }

    public function getDrawDate(): ?\DateTimeImmutable
    {
        return $this->drawDate;
    }

    public function setDrawDate(?\DateTimeInterface $drawDate): self
    {
        $this->drawDate = null === $drawDate ? null : \DateTimeImmutable::createFromInterface($drawDate);

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getPrizes(): Collection
    {
        return $this->prizes;
    }

    public function addPrize(LotteryPrize $prize): self
    {
        if (!$this->prizes->contains($prize)) {
            $this->prizes->add($prize);
            $prize->setLottery($this);
        }

        return $this;
    }

    public function removePrize(LotteryPrize $prize): self
    {
        if ($this->prizes->removeElement($prize)) {
            if ($prize->getLottery() === $this) {
                $prize->setLottery(null);
            }
        }

        return $this;
    }

    public function getTickets(): Collection
    {
        return $this->tickets;
    }

    public function addTicket(LotteryTicket $ticket): self
    {
        if (!$this->tickets->contains($ticket)) {
            $this->tickets->add($ticket);
            $ticket->setLottery($this);
        }

        return $this;
    }

    public function removeTicket(LotteryTicket $ticket): self
    {
        if ($this->tickets->removeElement($ticket)) {
            if ($ticket->getLottery() === $this) {
                $ticket->setLottery(null);
            }
        }

        return $this;
    }

    public function getVideos(): Collection
    {
        return $this->videos;
    }

    public function addVideo(LotteryVideo $video): self
    {
        if (!$this->videos->contains($video)) {
            $this->videos->add($video);
            $video->setLottery($this);
        }

        return $this;
    }

    public function removeVideo(LotteryVideo $video): self
    {
        if ($this->videos->removeElement($video)) {
            if ($video->getLottery() === $this) {
                $video->setLottery(null);
            }
        }

        return $this;
    }

    public function getCreation(): ?\DateTimeImmutable
    {
        return $this->creation;
    }

    public function setCreation(?\DateTimeInterface $creation): self
    {
        $this->creation = null === $creation ? null : \DateTimeImmutable::createFromInterface($creation);

        return $this;
    }

    public function getModification(): ?\DateTimeImmutable
    {
        return $this->modification;
    }

    public function setModification(?\DateTimeInterface $modification): self
    {
        $this->modification = null === $modification ? null : \DateTimeImmutable::createFromInterface($modification);

        return $this;
    }
}
