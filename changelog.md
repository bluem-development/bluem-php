# Changes per release

## Major version 2
### 2.7.9:
- Use HTTPS for IP geolocation with a 500 ms connection timeout and a 1.5 second total timeout. Reuse the result for the same IP within a web request.
- Keep identity verification required when geolocation fails or returns an unassigned country code. Only a valid foreign country code exempts a customer under the Netherlands-only filter.

### 2.7.8:
- Include an explicitly selected iDIN bank or itsme (`BMIDBEBB`) in identity requests. Validate the BIC when building XML and place the wallet after any additional debtor data as required by EIdentity.xsd. Requests without a selection still omit the wallet.
- Honor the configured `minAge` when generating an identity age check. The default remains 18. Configured values must be between 1 and 99.

### 2.7.7:
- Validate the selected bank BIC when generating eMandate XML, including direct wallet and payment detail overrides. This prevents CORE-only Green Mandate BICs from being used for B2B mandates. Bank preselection remains optional.
- Read the webhook entrance code from the update element and include `MaxAmount` in mandate acceptance reports. Return an empty array when the report is absent.
- Use PHP's built-in `RuntimeException` for mandate status errors so error handling works without development dependencies.

### 2.7.6:
- Security: require `robrichards/xmlseclibs` 5.0.3 or newer within the 5.x series, replacing unsupported 4.x and addressing GHSA-c6f7-963g-57x7 and the empty-HMAC-key issue. `phpseclib/phpseclib` remains at 3.0.60 or newer. The SDK's public webhook API and PHP >=8.3 requirement are unchanged; applications that constrain xmlseclibs to 4.x must update that constraint.
- PHP 8.5 compatibility: removed deprecated, redundant `curl_close()` calls in the HTTP transport and IPAPI extension, without changing request or response handling.
- Extended regression coverage for malformed signatures, untrusted embedded certificates, successful cURL responses and transport failures without deprecations. Verified synthetic RSA-SHA256/512 signatures generated with xmlseclibs 4.0.2 against 5.0.3 and rejection of tampered variants.

### 2.7.5:
- Security: updated `phpseclib/phpseclib` to 3.0.60 and reject earlier versions when resolving SDK dependencies. `robrichards/xmlseclibs` remains on the 4.x series; the webhook API is unchanged.
- Updated development-only `vlucas/phpdotenv` and its required dependencies to resolve security advisories.
- Documented `New` and `Failure` iDIN identity statuses.

### 2.7.4:
- Upgraded `robrichards/xmlseclibs` to 4.0.2 or newer within the 4.x series. Applications that constrain xmlseclibs to 3.x must update that constraint before upgrading the SDK. Webhook signature tests now use the enveloped-signature transform and verify rejection of a wrong signing key.

### 2.7.3:
- Added itsme (`BMIDBEBB`) to the iDIN bank list.

### 2.7.2:
- Added Adyen (`ADYBNL2A`) and BUUT (`BUUTNL2A`) to the ePayments iDEAL issuing bank BIC list.

### 2.7.1:
- Released Wero payment support introduced in 2.7.
- Fixed CreditCard request serialization so a provided `SecurityCode` is included in the XML output.

### 2.7:
- Added Wero payment support through `PaymentBluemRequest::setPaymentMethodToWero()`.
- Wero requests use the `<DebtorWallet><Wero></Wero></DebtorWallet>` XML wallet element defined by `EPayment.xsd`.

### 2.5:
- Migrated away from deprecated XML signature validation package
- Set minimum PHP to 8.3

### 2.4:
- Added Bancontact support

### 2.3.2.4
- Added bank 'N26' to ePayments BIC list.
- Restructured code for Magento compatibility.

### 2.3.2.3
Updated certificates.

### 2.3.2.2
Updated BIC epayments list.

### 2.3.2
Added BIC to mandate request.

### 2.3.1
Added BIC to identity request.

### 2.3
Added PHP 8+ support.

### 2.2
Webhooks and new payment methods
- Added explicit webhook functionality and relevant documentation
- Support for PayPal, Creditcards, SOFORT and Carte Bancaire

### 2.1
Major improvement in code style.
- Added `$bluem->getConfig($key)` method to retrieve a configuration value.
- Added `$bluem->setConfig($key, $value)` method to set a configuration value.
- Added several validation steps
- Added more unit testing coverage
- Separated more responsibilities for cleaner code

###s before 2.1

#### 2.0.12
Allowing the verification if the current IP is based in the Netherlands utilizing a geolocation integration *(IP-API).

```php
$bluem->VerifyIPIsNetherlands();
// returns bool true if NL or error, returns false if no error and other country.
```
*This feature can be used to determine whether to use iDIN identity checking in any application, as this supports only Dutch banks.*

#### 2.0.2:

Triodos Bank, BIC TRIONL2U no longer supported for Identity requests as of 1 june 2021. See: https://www.triodos.nl/veelgestelde-vragen/kan-ik-idin-gebruiken?id=4de127e85eee

- If you use the [Preselection of banks using the DebtorWallet](https://github.com/bluem-development/bluem-php#debtorwallet-preselecting-a-bank-for-mandate-payment-or-identity-request), you will have to update this library to ensure Triodos is no longer an option for iDIN. If you do not do this, customers that select Triodos will be presented with an error.

- If you use the Bluem portal, you don't need to act. This change is already applied within the Bluem portal.

#### 2.0.1:
Major release with more stability, validation and features.

Please note: The main Integration class is called Bluem, so to include it, use:
```php
$bluem = new Bluem($config);
```
Or use a class alias to ensure code functioning. This is a refactor since version 1.x.

Furthermore, all generally available functions are still available.

---

No earlier changelog was recorded. Please refer to the [commit log](https://github.com/bluem-development/bluem-php/commits/master) for more information.
