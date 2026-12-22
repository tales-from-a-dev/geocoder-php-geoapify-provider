# [Geoapify](https://www.geoapify.com/) Geocoder provider

[![Tests](https://img.shields.io/github/actions/workflow/status/tales-from-a-dev/geocoder-php-geoapify-provider/provider.yml?label=tests&style=for-the-badge)](https://github.com/tales-from-a-dev/geocoder-php-geoapify-provider/actions/workflows/provider.yml)
![PHP Version](https://img.shields.io/badge/php->=8.2-4f5b93.svg?style=for-the-badge)
[![Packagist Version](https://img.shields.io/packagist/v/tales-from-a-dev/geocoder-php-geoapify-provider?style=for-the-badge)](https://packagist.org/packages/tales-from-a-dev/geocoder-php-geoapify-provider)
[![License](https://img.shields.io/github/license/tales-from-a-dev/geocoder-php-geoapify-provider?style=for-the-badge)](https://github.com/tales-from-a-dev/geocoder-php-geoapify-provider/blob/main/LICENSE)

> [!NOTE]
> [Geocoder PHP](https://github.com/geocoder-php/Geocoder) is a PHP library which helps you build geo-aware applications by providing a powerful abstraction layer for geocoding manipulations.

This is the [Geoapify](https://www.geoapify.com/) provider for the PHP Geocoder. It supports forward and reverse geocoding, but not IP addresses.

## Install

```bash
composer require tales-from-a-dev/geocoder-php-geoapify-provider
```

You also need a [PSR-18 HTTP client](https://packagist.org/providers/psr/http-client-implementation), a [PSR-17 factory](https://packagist.org/providers/psr/http-factory-implementation) and a [Geoapify API key](https://myprojects.geoapify.com/).

## Usage

```php
use Geocoder\Provider\Geoapify\Geoapify;
use Geocoder\Query\GeocodeQuery;
use Geocoder\Query\ReverseQuery;
use Http\Discovery\Psr18ClientDiscovery;

$provider = new Geoapify(Psr18ClientDiscovery::find(), 'your-api-key');

$addresses = $provider->geocodeQuery(GeocodeQuery::create('10 Downing St, London')->withLocale('en'));
$addresses = $provider->reverseQuery(ReverseQuery::fromCoordinates(48.8506, 2.3086));
```

Results are `GeoapifyAddress` objects. On top of the standard Geocoder fields, they expose `getId()`, `getName()`, `getFormattedAddress()`, `getResultType()`, `getConfidence()`, `getDistance()` and `getAttribution()`, all nullable.

See the [Geocoder PHP README file](https://github.com/geocoder-php/Geocoder/blob/master/README.md) for general usage.

### Options

Pass these with `withData()`:

- `type` (forward and reverse): a `Geocoder\Provider\Geoapify\Enum\Type` case or its value (`country`, `state`, `city`, `postcode`, `street`, `amenity`, `locality` or `building`). `building` only works with reverse queries. Anything else throws an `InvalidArgument` exception.
- `filter` (forward): restricts the results, for example `countrycode:fr,be` or `circle:2.35,48.85,5000`. Query bounds are sent as a `rect` filter, unless your own filter already contains one. Bounds crossing the 180th meridian throw an `InvalidArgument` exception, because Geoapify does not support them.
- `bias` (forward): favours some results without excluding the others, for example `proximity:2.35,48.85`.
- `autocomplete` (forward): set it to `true` to search from partial text, for example in a search-as-you-type field. It calls the [autocomplete endpoint](https://apidocs.geoapify.com/docs/geocoding/address-autocomplete/) and works with all the options above. Anything other than a boolean throws an `InvalidArgument` exception.

```php
$query = GeocodeQuery::create('Springfield')
    ->withData('type', 'city')
    ->withData('filter', 'countrycode:us');

$query = GeocodeQuery::create('20 avenue de seg')
    ->withData('autocomplete', true)
    ->withData('filter', 'countrycode:fr');
```

See the [Geoapify documentation](https://apidocs.geoapify.com/docs/geocoding/forward-geocoding/) for the full syntax.

> [!IMPORTANT]
> Without a `bias`, Geoapify favours results in the country of the calling IP address, which is your server's. Use `->withData('bias', 'countrycode:none')` to turn this off.

### API key in error messages

Geoapify expects the API key in the URL. The provider masks it in the messages of its own exceptions, but exceptions thrown by your HTTP client, such as network errors, may still contain the full URL.

### Attribution

Results come from sources such as OpenStreetMap, which have their own licenses. `getAttribution()` returns the credit supplied with each result. Check the Geoapify terms for what your plan requires you to display.

## Tests

```bash
composer test
```

The integration tests replay the responses stored in `tests/.cached_responses`. To record them again, delete these files and run the tests with the `GEOAPIFY_API_KEY` environment variable set.

## Credits

* [Romain Monteil](https://github.com/ker0x)
* [All contributors](https://github.com/tales-from-a-dev/geocoder-php-geoapify-provider/graphs/contributors)

## License

This library is under the MIT license.  
For the whole copyright, see the [LICENSE](LICENSE) file distributed with this source code.
