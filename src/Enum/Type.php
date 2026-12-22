<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify\Enum;

enum Type: string
{
    case Country = 'country';
    case State = 'state';
    case City = 'city';
    case Postcode = 'postcode';
    case Street = 'street';
    case Amenity = 'amenity';
    case Locality = 'locality';
    case Building = 'building';
}
