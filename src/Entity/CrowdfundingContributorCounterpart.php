<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'crowdfunding_contributor_counterpart')]
class CrowdfundingContributorCounterpart
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CrowdfundingContributor::class, inversedBy: 'contributorCounterparts')]
    #[ORM\JoinColumn(nullable: false)]
    private ?CrowdfundingContributor $contributor = null;

    #[ORM\ManyToOne(targetEntity: CrowdfundingCounterpart::class, inversedBy: 'contributorCounterparts')]
    #[ORM\JoinColumn(nullable: false)]
    private ?CrowdfundingCounterpart $counterpart = null;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $quantity = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContributor(): ?CrowdfundingContributor
    {
        return $this->contributor;
    }

    public function setContributor(?CrowdfundingContributor $contributor): self
    {
        $this->contributor = $contributor;

        return $this;
    }

    public function getCounterpart(): ?CrowdfundingCounterpart
    {
        return $this->counterpart;
    }

    public function setCounterpart(?CrowdfundingCounterpart $counterpart): self
    {
        $this->counterpart = $counterpart;

        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }
}
