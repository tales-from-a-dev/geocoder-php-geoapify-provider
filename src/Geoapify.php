<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify;

use Geocoder\Collection;
use Geocoder\Exception\InvalidArgument;
use Geocoder\Exception\InvalidCredentials;
use Geocoder\Exception\InvalidServerResponse;
use Geocoder\Exception\UnsupportedOperation;
use Geocoder\Http\Provider\AbstractHttpProvider;
use Geocoder\Model\AddressBuilder;
use Geocoder\Model\AddressCollection;
use Geocoder\Provider\Geoapify\Enum\Type;
use Geocoder\Provider\Geoapify\Model\GeoapifyAddress;
use Geocoder\Query\GeocodeQuery;
use Geocoder\Query\Query;
use Geocoder\Query\ReverseQuery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;

final class Geoapify extends AbstractHttpProvider
{
    public const PROVIDER_NAME = 'geoapify';
    public const API_URL = 'https://api.geoapify.com/v1/geocode';

    public function __construct(
        ClientInterface $client,
        #[\SensitiveParameter]
        private readonly string $apiKey,
    ) {
        if ('' === $apiKey) {
            throw new InvalidCredentials('No API key provided.');
        }

        parent::__construct($client);
    }

    public function geocodeQuery(GeocodeQuery $query): Collection
    {
        if (filter_var($query->getText(), \FILTER_VALIDATE_IP)) {
            throw new UnsupportedOperation('The Geoapify provider does not support IP addresses.');
        }

        $type = $this->getType($query);
        if (Type::Building === $type) {
            throw new InvalidArgument('The "building" type is only supported by reverse queries.');
        }

        return $this->executeQuery($this->isAutocomplete($query) ? 'autocomplete' : 'search', [
            'text' => $query->getText(),
            'limit' => $query->getLimit(),
            'lang' => $this->getLanguage($query),
            'type' => $type?->value,
            'filter' => $this->getFilter($query),
            'bias' => $this->getStringOption($query, 'bias'),
        ]);
    }

    public function reverseQuery(ReverseQuery $query): Collection
    {
        $coordinates = $query->getCoordinates();

        return $this->executeQuery('reverse', [
            'lat' => $coordinates->getLatitude(),
            'lon' => $coordinates->getLongitude(),
            'limit' => $query->getLimit(),
            'lang' => $this->getLanguage($query),
            'type' => $this->getType($query)?->value,
        ]);
    }

    public function getName(): string
    {
        return self::PROVIDER_NAME;
    }

    protected function getParsedResponse(RequestInterface $request): string
    {
        try {
            return parent::getParsedResponse($request);
        } catch (InvalidServerResponse $e) {
            // Not chained as previous: the original message contains the API key
            throw new InvalidServerResponse($this->maskApiKey($e->getMessage()), $e->getCode());
        }
    }

    private function maskApiKey(string $text): string
    {
        return str_replace(rawurlencode($this->apiKey), '[apikey]', $text);
    }

    private function isAutocomplete(GeocodeQuery $query): bool
    {
        $autocomplete = $query->getData('autocomplete') ?? false;
        if (!\is_bool($autocomplete)) {
            throw new InvalidArgument(\sprintf('The "autocomplete" option must be a boolean, "%s" given.', get_debug_type($autocomplete)));
        }

        return $autocomplete;
    }

    private function getType(Query $query): ?Type
    {
        $type = $query->getData('type');
        if (null === $type || '' === $type) {
            return null;
        }

        if ($type instanceof Type) {
            return $type;
        }

        $type = \is_string($type) ? Type::tryFrom($type) : null;

        return $type ?? throw new InvalidArgument(\sprintf('The "type" option must be a "%s" case or one of "%s".', Type::class, implode('", "', array_column(Type::cases(), 'value'))));
    }

    private function getStringOption(Query $query, string $name): ?string
    {
        $value = $query->getData($name);
        if (null === $value || '' === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new InvalidArgument(\sprintf('The "%s" option must be a string, "%s" given.', $name, get_debug_type($value)));
        }

        return $value;
    }

    private function getLanguage(Query $query): ?string
    {
        $locale = $query->getLocale() ?? '';
        $language = strtolower(substr($locale, 0, strcspn($locale, '_-.@')));

        return '' === $language ? null : $language;
    }

    private function getFilter(GeocodeQuery $query): ?string
    {
        $filter = $this->getStringOption($query, 'filter');
        $bounds = $query->getBounds();
        if (null === $bounds) {
            return $filter;
        }

        $filters = null === $filter ? [] : explode('|', $filter);
        foreach ($filters as $item) {
            // Geoapify accepts only one filter of each kind
            if (str_starts_with($item, 'rect:')) {
                return $filter;
            }
        }

        if ($bounds->getWest() > $bounds->getEast()) {
            throw new InvalidArgument('The Geoapify provider does not support bounds crossing the 180th meridian.');
        }

        $filters[] = \sprintf('rect:%F,%F,%F,%F', $bounds->getWest(), $bounds->getSouth(), $bounds->getEast(), $bounds->getNorth());

        return implode('|', $filters);
    }

    /**
     * @param array<string, string|int|float|null> $parameters
     */
    private function executeQuery(string $endpoint, array $parameters): AddressCollection
    {
        $url = \sprintf(
            '%s/%s?%s',
            self::API_URL,
            $endpoint,
            http_build_query([...$parameters, 'format' => 'json', 'apiKey' => $this->apiKey], '', '&', \PHP_QUERY_RFC3986)
        );

        $json = json_decode($this->getUrlContents($url));
        if (!$json instanceof \stdClass || !\is_array($json->results ?? null)) {
            throw InvalidServerResponse::create($this->maskApiKey($url));
        }

        $addresses = [];
        foreach ($json->results as $result) {
            if (!$result instanceof \stdClass) {
                throw InvalidServerResponse::create($this->maskApiKey($url));
            }

            $addresses[] = $this->jsonResultToLocation($result);
        }

        return new AddressCollection($addresses);
    }

    private function jsonResultToLocation(\stdClass $result): GeoapifyAddress
    {
        $countryCode = $this->toString($result->country_code ?? null);

        $builder = new AddressBuilder($this->getName());
        $builder
            ->setStreetNumber($this->toString($result->housenumber ?? null))
            ->setStreetName($this->toString($result->street ?? null))
            ->setPostalCode($this->toString($result->postcode ?? null))
            ->setLocality($this->toString($result->city ?? null))
            ->setSubLocality($this->toString($result->suburb ?? $result->district ?? null))
            ->setCountry($this->toString($result->country ?? null))
            ->setCountryCode(null === $countryCode ? null : strtoupper($countryCode))
            ->setTimezone($this->toString($result->timezone->name ?? null))
        ;

        $latitude = $this->toFloat($result->lat ?? null);
        $longitude = $this->toFloat($result->lon ?? null);
        if (null !== $latitude && null !== $longitude) {
            $builder->setCoordinates($latitude, $longitude);
        }

        $south = $this->toFloat($result->bbox->lat1 ?? null);
        $west = $this->toFloat($result->bbox->lon1 ?? null);
        $north = $this->toFloat($result->bbox->lat2 ?? null);
        $east = $this->toFloat($result->bbox->lon2 ?? null);
        if (null !== $south && null !== $west && null !== $north && null !== $east) {
            $builder->setBounds($south, $west, $north, $east);
        }

        $state = $this->toString($result->state ?? null);
        if (null !== $state) {
            $builder->addAdminLevel(1, $state, $this->toString($result->state_code ?? null));
        }

        $county = $this->toString($result->county ?? null);
        if (null !== $county) {
            $builder->addAdminLevel(2, $county, $this->toString($result->county_code ?? null));
        }

        /** @var GeoapifyAddress $address */
        $address = $builder->build(GeoapifyAddress::class);

        return $address
            ->withId($this->toString($result->place_id ?? null))
            ->withName($this->toString($result->name ?? null))
            ->withFormattedAddress($this->toString($result->formatted ?? null))
            ->withResultType($this->toString($result->result_type ?? null))
            ->withConfidence($this->toFloat($result->rank->confidence ?? null))
            ->withDistance($this->toFloat($result->distance ?? null))
            ->withAttribution($this->toString($result->datasource->attribution ?? null))
        ;
    }

    private function toString(mixed $value): ?string
    {
        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : null;
    }

    private function toFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
