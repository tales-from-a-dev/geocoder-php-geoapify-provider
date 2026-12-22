<?php

declare(strict_types=1);

namespace Geocoder\Provider\Geoapify\Tests;

use Geocoder\IntegrationTest\ProviderIntegrationTest;
use Geocoder\Provider\Geoapify\Geoapify;
use Psr\Http\Client\ClientInterface;

final class IntegrationTest extends ProviderIntegrationTest
{
    protected bool $testIpv4 = false;

    protected bool $testIpv6 = false;

    protected array $skippedTests = [
        'testReverseQueryWithNoResults' => 'Geoapify returns a place named "Earth" for these coordinates.',
    ];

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
