<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify\Model;

use Geocoder\Model\Address;

final class GeoapifyAddress extends Address
{
    private ?string $id = null;
    private ?string $name = null;
    private ?string $formattedAddress = null;
    private ?string $resultType = null;
    private ?float $confidence = null;
    private ?float $distance = null;
    private ?string $attribution = null;

    public function getId(): ?string
    {
        return $this->id;
    }

    public function withId(?string $id): self
    {
        $new = clone $this;
        $new->id = $id;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function withName(?string $name): self
    {
        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getFormattedAddress(): ?string
    {
        return $this->formattedAddress;
    }

    public function withFormattedAddress(?string $formattedAddress): self
    {
        $new = clone $this;
        $new->formattedAddress = $formattedAddress;

        return $new;
    }

    public function getResultType(): ?string
    {
        return $this->resultType;
    }

    public function withResultType(?string $resultType): self
    {
        $new = clone $this;
        $new->resultType = $resultType;

        return $new;
    }

    public function getConfidence(): ?float
    {
        return $this->confidence;
    }

    public function withConfidence(?float $confidence): self
    {
        $new = clone $this;
        $new->confidence = $confidence;

        return $new;
    }

    public function getDistance(): ?float
    {
        return $this->distance;
    }

    public function withDistance(?float $distance): self
    {
        $new = clone $this;
        $new->distance = $distance;

        return $new;
    }

    public function getAttribution(): ?string
    {
        return $this->attribution;
    }

    public function withAttribution(?string $attribution): self
    {
        $new = clone $this;
        $new->attribution = $attribution;

        return $new;
    }
}
