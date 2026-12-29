<?php

/**
 * © 2026 - Bluem Payment & Identity: https://bluem.nl
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Bluem\BluemPHP\Helpers;

use Bluem\BluemPHP\Exceptions\InvalidBluemConfigurationException;
use Bluem\BluemPHP\Validators\BluemConfigurationValidator;
use Exception;
use RuntimeException;

class BluemConfiguration
{
    private const string TESTING_ENVIRONMENT = 'test';

    public mixed $environment;

    public mixed $senderID;

    public mixed $brandID;

    public mixed $accessToken;

    public mixed $merchantReturnURLBase;

    private readonly BluemConfigurationValidator $validator;

    public mixed $test_accessToken;

    public mixed $IDINBrandID;

    public int $minAge = 18;

    public mixed $sequenceType;

    public mixed $merchantID;

    public ?string $production_accessToken;

    public ?string $expectedReturnStatus;

    public ?string $eMandateReason;

    public ?string $localInstrumentCode;

    /**
     * this is given by the bank and never changed (default 0)
     */
    public string $merchantSubID;
    // @todo: consider deprecating this?

    // additional helper flags
    /**
     * Allows for testing webhook on local environments with no HTTPS check and verbose output.
     */
    public bool $webhookDebug = false;

    public ?string $paymentBrandID = '';

    /**
     * An object containing the configuration for the Bluem integration. Can be an array or object
     *
     *
     * @throws Exception
     */
    public function __construct(object|array $raw)
    {
        if (is_array($raw)) {
            $raw = (object) $raw;
        }

        $this->validator = new BluemConfigurationValidator();

        $validated = $this->validator->validate($raw);

        if ($validated === false) {
            throw new InvalidBluemConfigurationException(
                'Bluem Configuration is not valid: ' . $this->errorsAsString()
            );
        }

        $this->environment           = $validated->environment ?? self::TESTING_ENVIRONMENT;
        $this->senderID              = $validated->senderID;
        $this->brandID               = $validated->brandID;
        $this->accessToken           = $validated->accessToken;

        $this->merchantReturnURLBase = $validated->merchantReturnURLBase ?? null;
        // @todo: if this is required, break. check that

        $this->test_accessToken = $validated->test_accessToken ?? null;

        if (isset($validated->minAge)) {
            if (!preg_match('/^[1-9][0-9]?$/D', (string) $validated->minAge)) {
                throw new InvalidBluemConfigurationException('Expected a minimum age between 1 and 99.');
            }
            $this->minAge = (int) $validated->minAge;
        }

        $this->IDINBrandID = $this->_assumeBrandID("Identity", $this->brandID);

        $this->sequenceType = $validated->sequenceType ?? null;

        $this->merchantID             = $validated->merchantID ?? null;
        $this->production_accessToken = $validated->production_accessToken ?? null;
        $this->expectedReturnStatus   = $validated->expectedReturnStatus ?? null;
        $this->eMandateReason         = $validated->eMandateReason ?? null;
        $this->localInstrumentCode    = $validated->localInstrumentCode ?? null;
        $this->merchantSubID          = "0";

        $this->webhookDebug = false;
    }

    public function errorsAsString(): string
    {
        return implode(", ", $this->validator->errors());
    }

    /**
     * Assume a brandID for a service based on another valid brandID
     */
    private function _assumeBrandID(string $service, string $brandID): string
    {
        if ($brandID === '' || $brandID === '0') {
            throw new RuntimeException("No brandID given");
        }

        $available_services = [
            'Identity',
            'Payment',
            'Mandate'
        ];

        if (!in_array($service, $available_services, true)) {
            throw new RuntimeException("Invalid service requested");
        }

        $prefix = str_replace($available_services, '', $brandID);
        return $prefix . ucfirst($service);
    }

    /**
     * Override the brandID for a specific service
     */
    public function setBrandId(string $selectedBrandID): void
    {
        $this->brandID = $selectedBrandID;
    }

    public function errors(): array
    {
        return $this->validator->errors();
    }
}
