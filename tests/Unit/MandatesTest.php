<?php

/*
 * © 2026 - Bluem Payment & Identity: https://bluem.nl
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Bluem\BluemPHP\Tests\Unit;

use Bluem\BluemPHP\Bluem;
use Bluem\BluemPHP\Contexts\MandatesContext;
use Bluem\BluemPHP\Validators\BluemXMLValidator;

class MandatesTest extends BluemTestCase
{
    public function testSupportsGreenMandateBicsForCoreOnly(): void
    {
        $coreContext = new MandatesContext('CORE');

        self::assertSame([
            'ABNANL2A', 'ASNBNL21', 'INGBNL2A', 'RABONL2U', 'RBRBNL21',
            'SNSBNL2A', 'TRIONL2U', 'BUNQNL2A', 'KNABNL2H', 'FVLBNL22',
            'REVOLT21', 'NTSBDEB1', 'OTHERBANK',
        ], $coreContext->getBICCodes());
        self::assertSame('Andere bank', $coreContext->getBICs()[12]->issuerName);

        self::assertSame(
            ['ABNANL2A', 'INGBNL2A', 'RABONL2U'],
            (new MandatesContext('B2B'))->getBICCodes()
        );
    }

    public function testCoreMandateRequestAcceptsAndSerializesGreenMandateBics(): void
    {
        $config = $this->getConfig();
        $config->localInstrumentCode = 'CORE';
        $config->merchantReturnURLBase = 'https://shop.invalid/return';
        $bluem = new Bluem($config);
        $validator = new BluemXMLValidator();

        foreach (['ABNANL2A', 'BUNQNL2A', 'KNABNL2H', 'FVLBNL22', 'REVOLT21', 'NTSBDEB1', 'OTHERBANK'] as $bic) {
            $request = $bluem->CreateMandateRequest('customer-1', 'order-1', 'mandate-1');
            $request->selectDebtorWallet($bic);

            self::assertTrue(
                $validator->validate($request->RequestContext(), $request->XmlString()),
                implode(', ', $validator->errorDetails ?? [])
            );
            self::assertStringContainsString('<BIC>' . $bic . '</BIC>', $request->XmlString());
        }
    }

    public function testB2BMandateRequestRejectsGreenMandateBics(): void
    {
        $request = $this->bluem->CreateMandateRequest('customer-1', 'order-1', 'mandate-1');

        $this->expectException(\Exception::class);
        $request->selectDebtorWallet('OTHERBANK');
    }

    public function testPortalSelectionOmitsWallet(): void
    {
        $request = $this->bluem->CreateMandateRequest('customer', 'order', 'mandate');
        self::assertStringNotContainsString('<DebtorWallet>', $request->XmlString());
    }

    public function testB2BRejectsGreenBankInPaymentDetailsAtSerialization(): void
    {
        $request = $this->bluem->CreateMandateRequest('customer', 'order', 'mandate');
        $request->selectDebtorWallet('ABNANL2A');
        $request->context->addPaymentMethodDetails(['BIC' => 'OTHERBANK']);

        $this->expectException(\Exception::class);
        $request->XmlString();
    }

    public function testB2BRejectsDirectGreenWalletAtSerialization(): void
    {
        $request = $this->bluem->CreateMandateRequest('customer', 'order', 'mandate');
        $request->debtorWallet = 'KNABNL2H';

        $this->expectException(\Exception::class);
        $request->XmlString();
    }
}
