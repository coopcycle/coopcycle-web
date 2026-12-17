<?php

namespace Tests\AppBundle\Address;

use AppBundle\Address\StreetAddressParser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

class StreetAddressParserTest extends TestCase
{
    /**
     * Replays the answers of http://libpostal.coopcycle.org/parse, recorded
     * against the real service.
     *
     * @param array<string, array<int, array{label: string, value: string}>> $fixtures
     */
    private function createParser(array $fixtures): StreetAddressParser
    {
        $client = new MockHttpClient(function (string $method, string $url) use ($fixtures): ResponseInterface {

            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            $address = $query['address'] ?? '';

            $this->assertArrayHasKey($address, $fixtures, sprintf('No libpostal fixture for "%s"', $address));

            return new MockResponse(json_encode($fixtures[$address]), ['http_code' => 200]);
        }, 'http://libpostal.example.com/');

        return new StreetAddressParser($client);
    }

    public function testKeepsOnlyTheStreetPart(): void
    {
        $parser = $this->createParser([
            '64 Rue Alexandre Dumas, 75011 Paris, France' => [
                ['label' => 'house_number', 'value' => '64'],
                ['label' => 'road', 'value' => 'rue alexandre dumas'],
                ['label' => 'postcode', 'value' => '75011'],
                ['label' => 'city', 'value' => 'paris'],
                ['label' => 'country', 'value' => 'france'],
            ],
        ]);

        $parsed = $parser->parse('64 Rue Alexandre Dumas, 75011 Paris, France', '75011', 'Paris');

        $this->assertSame('64 Rue Alexandre Dumas', $parsed->streetAddress);
        $this->assertSame('75011', $parsed->postalCode);
        $this->assertSame('Paris', $parsed->city);
    }

    /**
     * "France" is both part of the street name and the country here, so the
     * components have to be matched in order, not with a global search.
     */
    public function testDoesNotTruncateAStreetNamedAfterACountry(): void
    {
        $parser = $this->createParser([
            '5 Avenue Anatole France, 75007 Paris, France' => [
                ['label' => 'house_number', 'value' => '5'],
                ['label' => 'road', 'value' => 'avenue anatole france'],
                ['label' => 'postcode', 'value' => '75007'],
                ['label' => 'city', 'value' => 'paris'],
                ['label' => 'country', 'value' => 'france'],
            ],
        ]);

        $parsed = $parser->parse('5 Avenue Anatole France, 75007 Paris, France', '75007', 'Paris');

        $this->assertSame('5 Avenue Anatole France', $parsed->streetAddress);
    }

    public function testKeepsCasingAccentsAndHouseNumberSuffixes(): void
    {
        $parser = $this->createParser([
            '12 bis rue du Général Leclerc, 69002 Lyon' => [
                ['label' => 'house_number', 'value' => '12 bis'],
                ['label' => 'road', 'value' => 'rue du général leclerc'],
                ['label' => 'postcode', 'value' => '69002'],
                ['label' => 'city', 'value' => 'lyon'],
            ],
        ]);

        $parsed = $parser->parse('12 bis rue du Général Leclerc, 69002 Lyon', '69002', 'Lyon');

        $this->assertSame('12 bis rue du Général Leclerc', $parsed->streetAddress);
    }

    public function testKeepsTheRecipientNamePrefixingTheStreet(): void
    {
        $parser = $this->createParser([
            'Chez Marcel, 3 Place Saint-Michel, 75005 Paris, France' => [
                ['label' => 'house', 'value' => 'chez marcel'],
                ['label' => 'house_number', 'value' => '3'],
                ['label' => 'road', 'value' => 'place saint-michel'],
                ['label' => 'postcode', 'value' => '75005'],
                ['label' => 'city', 'value' => 'paris'],
                ['label' => 'country', 'value' => 'france'],
            ],
        ]);

        $parsed = $parser->parse('Chez Marcel, 3 Place Saint-Michel, 75005 Paris, France', '75005', 'Paris');

        $this->assertSame('Chez Marcel, 3 Place Saint-Michel', $parsed->streetAddress);
    }

    public function testFillsPostalCodeAndCityWhenTheyAreNotKnown(): void
    {
        $parser = $this->createParser([
            'Carrer de Mallorca, 401, 08013 Barcelona, Spain' => [
                ['label' => 'road', 'value' => 'carrer de mallorca'],
                ['label' => 'house_number', 'value' => '401'],
                ['label' => 'postcode', 'value' => '08013'],
                ['label' => 'city', 'value' => 'barcelona'],
                ['label' => 'country', 'value' => 'spain'],
            ],
        ]);

        $parsed = $parser->parse('Carrer de Mallorca, 401, 08013 Barcelona, Spain');

        $this->assertSame('Carrer de Mallorca, 401', $parsed->streetAddress);
        $this->assertSame('08013', $parsed->postalCode);
        $this->assertSame('Barcelona', $parsed->city);
    }

    public function testLeavesAnAlreadyCleanStreetAddressUntouched(): void
    {
        $parser = $this->createParser([
            '64 Rue Alexandre Dumas' => [
                ['label' => 'house_number', 'value' => '64'],
                ['label' => 'road', 'value' => 'rue alexandre dumas'],
            ],
        ]);

        $parsed = $parser->parse('64 Rue Alexandre Dumas', '75011', 'Paris');

        $this->assertSame('64 Rue Alexandre Dumas', $parsed->streetAddress);
        $this->assertSame('75011', $parsed->postalCode);
        $this->assertSame('Paris', $parsed->city);
    }

    public function testFallsBackToKnownComponentsWhenLibpostalIsUnreachable(): void
    {
        $client = new MockHttpClient(function (): ResponseInterface {
            throw new TransportException('Connection refused');
        }, 'http://libpostal.example.com/');

        $parser = new StreetAddressParser($client);

        $parsed = $parser->parse('64 Rue Alexandre Dumas, 75011 Paris, France', '75011', 'Paris');

        $this->assertSame('64 Rue Alexandre Dumas', $parsed->streetAddress);
        $this->assertSame('75011', $parsed->postalCode);
        $this->assertSame('Paris', $parsed->city);
    }

    /**
     * Without libpostal and without a known postcode/city, we have nothing to
     * strip — sending the address unchanged is better than mangling it.
     */
    public function testFallbackLeavesTheAddressUntouchedWhenNothingIsKnown(): void
    {
        $client = new MockHttpClient(function (): ResponseInterface {
            throw new TransportException('Connection refused');
        }, 'http://libpostal.example.com/');

        $parser = new StreetAddressParser($client);

        $parsed = $parser->parse('64 Rue Alexandre Dumas, 75011 Paris, France');

        $this->assertSame('64 Rue Alexandre Dumas, 75011 Paris, France', $parsed->streetAddress);
    }

    public function testHandlesAnEmptyStreetAddress(): void
    {
        $client = new MockHttpClient([], 'http://libpostal.example.com/');

        $parser = new StreetAddressParser($client);

        $parsed = $parser->parse(null, '75011', 'Paris');

        $this->assertSame('', $parsed->streetAddress);
        $this->assertSame('75011', $parsed->postalCode);
    }
}
