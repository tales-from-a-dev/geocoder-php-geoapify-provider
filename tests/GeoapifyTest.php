<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify\Tests;

use Geocoder\Exception\InvalidArgument;
use Geocoder\Exception\InvalidCredentials;
use Geocoder\Exception\InvalidServerResponse;
use Geocoder\Exception\UnsupportedOperation;
use Geocoder\IntegrationTest\BaseTestCase;
use Geocoder\Model\Bounds;
use Geocoder\Provider\Geoapify\Enum\Type;
use Geocoder\Provider\Geoapify\Geoapify;
use Geocoder\Provider\Geoapify\Model\GeoapifyAddress;
use Geocoder\Query\GeocodeQuery;
use Geocoder\Query\ReverseQuery;
use Psr\Http\Message\RequestInterface;

final class GeoapifyTest extends BaseTestCase
{
    private const EMPTY_RESPONSE = '{"results":[]}';

    private ?RequestInterface $request = null;

    protected function getCacheDir(): ?string
    {
        return null;
    }

    public function testGetName(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(), 'key');

        $name = $provider->getName();

        $this->assertSame('geoapify', $name);
    }

    public function testEmptyApiKey(): void
    {
        $client = $this->getMockedHttpClient();

        $this->expectException(InvalidCredentials::class);
        new Geoapify($client, '');
    }

    public function testGeocodeRequest(): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('10 rue de Rivoli & co')
            ->withLimit(3)
            ->withLocale('fr_FR')
            ->withData('type', 'street')
            ->withData('filter', 'countrycode:fr')
            ->withData('bias', 'countrycode:none');

        $provider->geocodeQuery($query);

        $this->assertSame('/v1/geocode/search', $this->request?->getUri()->getPath());
        $this->assertSame([
            'text' => '10 rue de Rivoli & co',
            'limit' => '3',
            'lang' => 'fr',
            'type' => 'street',
            'filter' => 'countrycode:fr',
            'bias' => 'countrycode:none',
            'format' => 'json',
            'apiKey' => 'key',
        ], $this->getRequestParameters());
    }

    public function testGeocodeRequestOmitsUnsetParameters(): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('Paris');

        $provider->geocodeQuery($query);

        $this->assertSame(['text', 'limit', 'format', 'apiKey'], array_keys($this->getRequestParameters()));
    }

    /**
     * @dataProvider provideAutocompleteOptions
     */
    public function testAutocompleteOption(?bool $autocomplete, string $expectedPath): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('20 avenue de seg')
            ->withLimit(3)
            ->withLocale('fr')
            ->withData('type', Type::Street)
            ->withData('filter', 'countrycode:fr')
            ->withData('bias', 'countrycode:none')
            ->withData('autocomplete', $autocomplete);

        $provider->geocodeQuery($query);

        $this->assertSame($expectedPath, $this->request?->getUri()->getPath());
        $this->assertSame([
            'text' => '20 avenue de seg',
            'limit' => '3',
            'lang' => 'fr',
            'type' => 'street',
            'filter' => 'countrycode:fr',
            'bias' => 'countrycode:none',
            'format' => 'json',
            'apiKey' => 'key',
        ], $this->getRequestParameters());
    }

    /**
     * @return iterable<string, array{?bool, string}>
     */
    public static function provideAutocompleteOptions(): iterable
    {
        yield 'enabled' => [true, '/v1/geocode/autocomplete'];
        yield 'disabled' => [false, '/v1/geocode/search'];
        yield 'null' => [null, '/v1/geocode/search'];
    }

    public function testReverseRequest(): void
    {
        $provider = $this->createRecordingProvider();
        $query = ReverseQuery::fromCoordinates(48.8506, 2.3086)
            ->withLimit(1)
            ->withLocale('pt-BR')
            ->withData('type', Type::Building);

        $provider->reverseQuery($query);

        $this->assertSame('/v1/geocode/reverse', $this->request?->getUri()->getPath());
        $this->assertSame([
            'lat' => '48.8506',
            'lon' => '2.3086',
            'limit' => '1',
            'lang' => 'pt',
            'type' => 'building',
            'format' => 'json',
            'apiKey' => 'key',
        ], $this->getRequestParameters());
    }

    /**
     * @dataProvider provideBoundsFilters
     */
    public function testBoundsFilter(?string $filter, string $expected): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('Paris')
            ->withBounds(new Bounds(48.8, 2.2, 48.9, 2.5))
            ->withData('filter', $filter);

        $provider->geocodeQuery($query);

        $this->assertSame($expected, $this->getRequestParameters()['filter']);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function provideBoundsFilters(): iterable
    {
        yield 'bounds only' => [null, 'rect:2.200000,48.800000,2.500000,48.900000'];
        yield 'combined with another filter' => ['countrycode:fr', 'countrycode:fr|rect:2.200000,48.800000,2.500000,48.900000'];
        yield 'custom rect wins' => ['countrycode:fr|rect:1,2,3,4', 'countrycode:fr|rect:1,2,3,4'];
    }

    public function testGeocodeMapsAllFields(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(<<<'JSON'
            {"results":[{
                "name":"Town Hall","housenumber":"10","street":"Main Street","postcode":"12345","city":"Springfield",
                "district":"North","suburb":"Old Town","county":"Clark","county_code":"CL","state":"Ohio","state_code":"OH",
                "country":"United States","country_code":"us","lat":39.92,"lon":-83.8,"distance":12.5,"result_type":"amenity",
                "formatted":"Town Hall, 10 Main Street, Springfield","place_id":"abc123",
                "datasource":{"sourcename":"openstreetmap","attribution":"© OpenStreetMap contributors"},
                "timezone":{"name":"America/New_York"},"rank":{"confidence":1},
                "bbox":{"lon1":-83.9,"lat1":39.9,"lon2":-83.7,"lat2":40.0}
            }]}
            JSON), 'key');

        $results = $provider->geocodeQuery(GeocodeQuery::create('Town Hall'));

        $this->assertCount(1, $results);
        $address = $results->first();
        $this->assertInstanceOf(GeoapifyAddress::class, $address);
        $this->assertSame('geoapify', $address->getProvidedBy());
        $this->assertSame(39.92, $address->getCoordinates()?->getLatitude());
        $this->assertSame(-83.8, $address->getCoordinates()?->getLongitude());
        $this->assertSame(['south' => 39.9, 'west' => -83.9, 'north' => 40.0, 'east' => -83.7], $address->getBounds()?->toArray());
        $this->assertSame('10', $address->getStreetNumber());
        $this->assertSame('Main Street', $address->getStreetName());
        $this->assertSame('12345', $address->getPostalCode());
        $this->assertSame('Springfield', $address->getLocality());
        $this->assertSame('Old Town', $address->getSubLocality());
        $this->assertSame('Ohio', $address->getAdminLevels()->get(1)->getName());
        $this->assertSame('OH', $address->getAdminLevels()->get(1)->getCode());
        $this->assertSame('Clark', $address->getAdminLevels()->get(2)->getName());
        $this->assertSame('CL', $address->getAdminLevels()->get(2)->getCode());
        $this->assertSame('United States', $address->getCountry()?->getName());
        $this->assertSame('US', $address->getCountry()?->getCode());
        $this->assertSame('America/New_York', $address->getTimezone());
        $this->assertSame('abc123', $address->getId());
        $this->assertSame('Town Hall', $address->getName());
        $this->assertSame('Town Hall, 10 Main Street, Springfield', $address->getFormattedAddress());
        $this->assertSame('amenity', $address->getResultType());
        $this->assertSame(1.0, $address->getConfidence());
        $this->assertSame(12.5, $address->getDistance());
        $this->assertSame('© OpenStreetMap contributors', $address->getAttribution());
    }

    public function testReverseWithMissingFields(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient('{"results":[{"lat":1,"lon":2,"district":"North"}]}'), 'key');

        $results = $provider->reverseQuery(ReverseQuery::fromCoordinates(1, 2));

        $address = $results->first();
        $this->assertInstanceOf(GeoapifyAddress::class, $address);
        $this->assertSame('North', $address->getSubLocality());
        $this->assertCount(0, $address->getAdminLevels());
        $this->assertNull($address->getBounds());
        $this->assertNull($address->getCountry());
        $this->assertNull($address->getTimezone());
        $this->assertNull($address->getId());
        $this->assertNull($address->getConfidence());
        $this->assertNull($address->getAttribution());
    }

    public function testGeocodeWithNoResults(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');

        $results = $provider->geocodeQuery(GeocodeQuery::create('nowhere'));

        $this->assertCount(0, $results);
    }

    /**
     * @dataProvider provideIpAddresses
     */
    public function testGeocodeIpAddress(string $ip): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(), 'key');
        $query = GeocodeQuery::create($ip);

        $this->expectException(UnsupportedOperation::class);
        $provider->geocodeQuery($query);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIpAddresses(): iterable
    {
        yield 'IPv4' => ['127.0.0.1'];
        yield 'IPv6' => ['::ffff:88.188.221.14'];
    }

    public function testGeocodeWithReverseOnlyType(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');
        $query = GeocodeQuery::create('Paris')->withData('type', Type::Building);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The "building" type is only supported by reverse queries.');
        $provider->geocodeQuery($query);
    }

    /**
     * @dataProvider provideInvalidTypes
     */
    public function testGeocodeWithInvalidType(mixed $type): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');
        $query = GeocodeQuery::create('Paris')->withData('type', $type);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The "type" option must be');
        $provider->geocodeQuery($query);
    }

    /**
     * @dataProvider provideInvalidTypes
     */
    public function testReverseWithInvalidType(mixed $type): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');
        $query = ReverseQuery::fromCoordinates(48.8506, 2.3086)->withData('type', $type);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The "type" option must be');
        $provider->reverseQuery($query);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideInvalidTypes(): iterable
    {
        yield 'unknown value' => ['foo'];
        yield 'not a string' => [1];
        yield 'object' => [new \stdClass()];
    }

    /**
     * @dataProvider provideInvalidBodies
     */
    public function testInvalidBody(string $body): void
    {
        $provider = new Geoapify($this->getMockedHttpClient($body), 'key');
        $query = GeocodeQuery::create('Paris');

        $this->expectException(InvalidServerResponse::class);
        $provider->geocodeQuery($query);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidBodies(): iterable
    {
        yield 'not JSON' => ['<html>'];
        yield 'not an object' => ['[]'];
        yield 'no results key' => ['{}'];
        yield 'results is not a list' => ['{"results":"foo"}'];
        yield 'result is not an object' => ['{"results":["foo"]}'];
    }

    public function testUnexpectedFieldTypes(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient('{"results":[{"housenumber":10,"street":["foo"],"lat":"1.5","lon":2,"timezone":"foo","distance":"bar"}]}'), 'key');

        $results = $provider->geocodeQuery(GeocodeQuery::create('Paris'));

        $address = $results->first();
        $this->assertInstanceOf(GeoapifyAddress::class, $address);
        $this->assertSame('10', $address->getStreetNumber());
        $this->assertNull($address->getStreetName());
        $this->assertSame(1.5, $address->getCoordinates()?->getLatitude());
        $this->assertNull($address->getTimezone());
        $this->assertNull($address->getDistance());
    }

    /**
     * @dataProvider provideLocales
     */
    public function testLanguage(string $locale, ?string $expected): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('Paris')->withLocale($locale);

        $provider->geocodeQuery($query);

        $this->assertSame($expected, $this->getRequestParameters()['lang'] ?? null);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideLocales(): iterable
    {
        yield 'language only' => ['FR', 'fr'];
        yield 'with encoding' => ['fr.UTF-8', 'fr'];
        yield 'with modifier' => ['ca@valencia', 'ca'];
        yield 'without language' => ['_FR', null];
        yield 'empty' => ['', null];
    }

    public function testEmptyOptionsAreOmitted(): void
    {
        $provider = $this->createRecordingProvider();
        $query = GeocodeQuery::create('Paris')
            ->withData('type', '')
            ->withData('filter', '')
            ->withData('bias', '');

        $provider->geocodeQuery($query);

        $this->assertSame(['text', 'limit', 'format', 'apiKey'], array_keys($this->getRequestParameters()));
    }

    /**
     * @dataProvider provideInvalidOptions
     */
    public function testInvalidOptionType(string $name, mixed $value): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');
        $query = GeocodeQuery::create('Paris')->withData($name, $value);

        $this->expectException(InvalidArgument::class);
        $provider->geocodeQuery($query);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideInvalidOptions(): iterable
    {
        yield 'filter' => ['filter', ['countrycode:fr']];
        yield 'bias' => ['bias', ['countrycode:fr']];
        yield 'autocomplete string' => ['autocomplete', 'true'];
        yield 'autocomplete integer' => ['autocomplete', 1];
    }

    public function testBoundsCrossingThe180thMeridian(): void
    {
        $provider = new Geoapify($this->getMockedHttpClient(self::EMPTY_RESPONSE), 'key');
        $query = GeocodeQuery::create('Suva')->withBounds(new Bounds(-20, 170, -10, -170));

        $this->expectException(InvalidArgument::class);
        $provider->geocodeQuery($query);
    }

    /**
     * @dataProvider provideFailedResponses
     */
    public function testApiKeyIsMaskedInExceptions(string $body, int $statusCode): void
    {
        $provider = new Geoapify($this->getMockedHttpClient($body, $statusCode), 'secret/key');
        $exception = null;

        try {
            $provider->geocodeQuery(GeocodeQuery::create('Paris'));
        } catch (InvalidServerResponse $exception) {
        }

        $this->assertNotNull($exception);
        $this->assertStringContainsString('apiKey=[apikey]', $exception->getMessage());
        $this->assertStringNotContainsString('secret', $exception->getMessage());
        $this->assertNull($exception->getPrevious());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideFailedResponses(): iterable
    {
        yield 'HTTP error' => ['', 500];
        yield 'empty body' => ['', 200];
        yield 'invalid JSON' => ['<html>', 200];
        yield 'invalid result' => ['{"results":["foo"]}', 200];
    }

    private function createRecordingProvider(): Geoapify
    {
        return new Geoapify($this->getMockedHttpClientCallback(function (RequestInterface $request): string {
            $this->request = $request;

            return self::EMPTY_RESPONSE;
        }), 'key');
    }

    /**
     * @return array<string, string>
     */
    private function getRequestParameters(): array
    {
        parse_str($this->request?->getUri()->getQuery() ?? '', $parameters);

        return $parameters;
    }
}
