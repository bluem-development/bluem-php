<?php

/*
 * © 2026 - Bluem Payment & Identity: https://bluem.nl
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Bluem\BluemPHP\Tests\Unit;

use Bluem\BluemPHP\Bluem;
use Bluem\BluemPHP\Contexts\IdentityContext;
use Bluem\BluemPHP\Exceptions\InvalidBluemConfigurationException;
use Bluem\BluemPHP\Interfaces\BluemResponseInterface;
use Bluem\BluemPHP\Requests\BluemRequest;
use Bluem\BluemPHP\Responses\ErrorBluemResponse;
use Bluem\BluemPHP\Tests\FakeHttpTransport;
use RuntimeException;

class BluemTest extends BluemTestCase
{
    public Bluem $bluem;
    private FakeHttpTransport $transport;

    /**
     * @throws InvalidBluemConfigurationException
     */
    protected function setUp(): void
    {
        // Mock the configuration as needed
        $mockedConfig = $this->getConfig();
        $this->transport = new FakeHttpTransport();
        $this->bluem = new Bluem($mockedConfig, $this->transport);
    }



    public function testConstructorWithValidConfig(): void
    {
        $this->assertInstanceOf(Bluem::class, $this->bluem);
    }

    public function testConstructorWithInvalidConfig(): void
    {
        $this->expectException(InvalidBluemConfigurationException::class);
        new Bluem(null);
    }


    public function testMandateWithValidParameters(): void
    {
        $this->transport->setResponse(
            200,
            <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<IdentityInterface createDateTime="2026-04-05T00:00:00Z" messageCount="1" mode="direct" senderID="S12345" type="TransactionRequest" version="1.0">
    <IdentityTransactionResponse entranceCode="20260405095326915">
        <TransactionURL>https://test.viamijnbank.net/identity/transaction/1234abcdef</TransactionURL>
        <TransactionID>1234abcdef</TransactionID>
        <DebtorReference>1234</DebtorReference>
    </IdentityTransactionResponse>
</IdentityInterface>
XML
        );

        $request = $this->bluem->CreateIdentityRequest(
            requestCategory: ['CustomerIDRequest', 'NameRequest'],
            description: 'Identificatie test',
            debtorReference: '1234',
            entranceCode: '20260405095326915',
            returnURL: 'http://localhost/code/etc/'
        );

        $response = $this->bluem->PerformRequest($request);

        $this->assertInstanceOf(BluemResponseInterface::class, $response);
        $this->assertNotInstanceOf(ErrorBluemResponse::class, $response);
        $this->assertNotSame('', $this->transport->lastUrl);
        $this->assertStringStartsWith('xmlRequest=', $this->transport->lastBody);
        $this->assertNotEmpty($this->transport->lastHeaders);
    }

    public function testOptionalIdentityWalletAndMinimumAge(): void
    {
        $config = $this->getConfig();
        $config->minAge = '21';
        $client = new Bluem($config, $this->transport);
        $request = $client->CreateIdentityRequest(
            ['AgeCheckRequest'],
            'Age',
            '1234',
            '20260405095326915',
            'https://example.org/'
        );
        self::assertStringNotContainsString('DebtorWallet', $request->XmlString());
        foreach (['BMIDBEBB', 'INGBNL2A'] as $bic) {
            $request->addAdditionalData('CustomerName', 'Example');
            $request->selectDebtorWallet($bic);
            $xml = new \DOMDocument();
            self::assertTrue($xml->loadXML($request->XmlString()));
            self::assertTrue($xml->schemaValidate(__DIR__ . '/../../validation/EIdentity.xsd'));
            $xpath = new \DOMXPath($xml);
            self::assertSame($bic, $xpath->evaluate('string(//DebtorWallet/IDIN/BIC)'));
            self::assertSame('21', $xpath->evaluate('string(//AgeCheckRequest/@ageOrOlder)'));
        }

        $request->debtorWallet = 'UNKNOWN1';
        $this->expectException(\Exception::class);
        $request->XmlString();
    }

    public function testMandateWithException(): void
    {
        $this->expectException(RuntimeException::class);
        $this->bluem->Mandate('', '', '');
    }

    public function testCreateMandateID(): void
    {
        $mandateID = $this->bluem->CreateMandateID('order_id', 'customer_id');
        $this->assertIsString($mandateID);
    }

    public function testPerformRequestWithInvalidXml(): void
    {
        // Mock a request that would generate invalid XML
        $mockBluemRequest = $this->createStub(BluemRequest::class);

        $mockBluemRequest->method('XmlString')
            ->willReturn('<xmla>Some invalid aaXML String</xmla>');

        $mockBluemRequest->method('HttpRequestURL')
            ->willReturn('https://example.com/api/request');
        $mockBluemRequest->method('RequestContext')->willReturn(new IdentityContext());

        $result = $this->bluem->PerformRequest($mockBluemRequest);
        $this->assertInstanceOf(ErrorBluemResponse::class, $result);
    }
}
