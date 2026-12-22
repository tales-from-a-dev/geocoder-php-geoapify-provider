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

        return $this->executeQuery('search', [
            'text' => $query->getText(),
            'limit' => $query->getLimit(),
            'lang' => $this->getLanguage($query),
            'type' => $type?->value,
            'filter' => $this->getFilter($query),
            'bias' => $query->getData('bias'),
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

    private function getType(Query $query): ?Type
    {
        $type = $query->getData('type');
        if (null === $type || $type instanceof Type) {
            return $type;
        }

        return Type::tryFrom((string) $type) ?? throw new InvalidArgument(\sprintf('The "%s" type is not supported by the Geoapify provider.', $type));
    }

    private function getLanguage(Query $query): ?string
    {
        $locale = $query->getLocale();
        if (null === $locale || '' === $locale) {
            return null;
        }

        return strtolower(substr($locale, 0, strcspn($locale, '_-')));
    }

    private function getFilter(GeocodeQuery $query): ?string
    {
        $filter = $query->getData('filter');
        $bounds = $query->getBounds();
        if (null === $bounds) {
            return $filter;
        }

        $filters = null === $filter || '' === $filter ? [] : explode('|', $filter);
        foreach ($filters as $item) {
            // Geoapify accepts only one filter of each kind
            if (str_starts_with($item, 'rect:')) {
                return $filter;
            }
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
            throw InvalidServerResponse::create($url);
        }

        return new AddressCollection(array_map($this->jsonResultToLocation(...), $json->results));
    }

    private function jsonResultToLocation(\stdClass $result): GeoapifyAddress
    {
        $builder = new AddressBuilder($this->getName());
        $builder
            ->setStreetNumber($result->housenumber ?? null)
            ->setStreetName($result->street ?? null)
            ->setPostalCode($result->postcode ?? null)
            ->setLocality($result->city ?? null)
            ->setSubLocality($result->suburb ?? $result->district ?? null)
            ->setCountry($result->country ?? null)
            ->setCountryCode(isset($result->country_code) ? strtoupper($result->country_code) : null)
            ->setTimezone($result->timezone->name ?? null)
        ;

        if (isset($result->lat, $result->lon)) {
            $builder->setCoordinates($result->lat, $result->lon);
        }

        if (isset($result->bbox->lat1, $result->bbox->lon1, $result->bbox->lat2, $result->bbox->lon2)) {
            $builder->setBounds($result->bbox->lat1, $result->bbox->lon1, $result->bbox->lat2, $result->bbox->lon2);
        }

        if (isset($result->state)) {
            $builder->addAdminLevel(1, $result->state, $result->state_code ?? null);
        }

        if (isset($result->county)) {
            $builder->addAdminLevel(2, $result->county, $result->county_code ?? null);
        }

        /** @var GeoapifyAddress $address */
        $address = $builder->build(GeoapifyAddress::class);

        return $address
            ->withId($result->place_id ?? null)
            ->withName($result->name ?? null)
            ->withFormattedAddress($result->formatted ?? null)
            ->withResultType($result->result_type ?? null)
            ->withConfidence($result->rank->confidence ?? null)
            ->withDistance($result->distance ?? null)
            ->withAttribution($result->datasource->attribution ?? null)
        ;
    }
}
