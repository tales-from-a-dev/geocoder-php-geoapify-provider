<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify\Tests;

use Geocoder\IntegrationTest\CachedResponseClient;
use Geocoder\IntegrationTest\ProviderIntegrationTest;
use Geocoder\Provider\Geoapify\Geoapify;
use Geocoder\Provider\Geoapify\Model\GeoapifyAddress;
use Geocoder\Query\GeocodeQuery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;

final class IntegrationTest extends ProviderIntegrationTest
{
    protected bool $testIpv4 = false;

    protected bool $testIpv6 = false;

    protected array $skippedTests = [
        'testReverseQueryWithNoResults' => 'Geoapify returns a place named "Earth" for these coordinates.',
    ];

    /**
     * @dataProvider providePartialTexts
     */
    public function testAutocomplete(string $text, string $expected): void
    {
        $client = new CachedResponseClient(Psr18ClientDiscovery::find(), $this->getCacheDir(), $this->getApiKey());
        $provider = $this->createProvider($client);
        $query = GeocodeQuery::create($text)
            ->withLocale('fr')
            ->withData('autocomplete', true)
            ->withData('filter', 'countrycode:fr');

        $results = $provider->geocodeQuery($query);

        $address = $results->first();
        $this->assertInstanceOf(GeoapifyAddress::class, $address);
        $this->assertStringContainsString($expected, $address->getFormattedAddress() ?? '');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePartialTexts(): iterable
    {
        yield 'address' => ['20 avenue de seg', 'Avenue de Ségur'];
        yield 'city' => ['Marsei', 'Marseille'];
    }

    protected function createProvider(ClientInterface $httpClient): Geoapify
    {
        return new Geoapify($httpClient, $this->getApiKey());
    }

    protected function getCacheDir(): string
    {
        return __DIR__.'/.cached_responses';
    }

    protected function getApiKey(): string
    {
        return $_SERVER['GEOAPIFY_API_KEY'] ?? 'test-api-key';
    }
}
