<?php

namespace Bluem\BluemPHP\Tests\Unit;

use Bluem\BluemPHP\Helpers\Now;
use Bluem\BluemPHP\Validators\WebhookSignatureValidation;
use Bluem\BluemPHP\Validators\WebhookValidator;
use DOMDocument;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

if (!defined("BLUEM_ENVIRONMENT_PRODUCTION")) {
    define("BLUEM_ENVIRONMENT_PRODUCTION", "prod");
}

if (!defined("BLUEM_ENVIRONMENT_TESTING")) {
    define("BLUEM_ENVIRONMENT_TESTING", "test");
}

if (!defined("BLUEM_ENVIRONMENT_ACCEPTANCE")) {
    define("BLUEM_ENVIRONMENT_ACCEPTANCE", "acc");
}

class WebhookSignatureValidationTest extends TestCase
{
    private string $privateKeyFilePath;
    private string $certificateFilePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetWebhookValidatorState();
        $this->createTemporaryCertificate();
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyFilePath);
        @unlink($this->certificateFilePath);

        parent::tearDown();
    }

    public function testValidRsaSha256SignaturePasses(): void
    {
        $validator = $this->createValidator();

        $validator->validate($this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256));

        $this->assertTrue($validator::$isValid, $validator->errorMessage());
    }

    public function testValidRsaSha512SignaturePasses(): void
    {
        $validator = $this->createValidator();

        $validator->validate($this->createSignedXml(XMLSecurityKey::RSA_SHA512, XMLSecurityDSig::SHA512));

        $this->assertTrue($validator::$isValid, $validator->errorMessage());
    }

    public function testTamperedSignedContentFailsReferenceValidation(): void
    {
        $validator = $this->createValidator();
        $signedXml = $this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256);

        $validator->validate(str_replace('<Status>valid</Status>', '<Status>tampered</Status>', $signedXml));

        $this->assertFalse($validator::$isValid);
        $this->assertStringContainsString('Reference Validation Failed', $validator->errorMessage());
    }

    public function testTamperedSignatureValueFailsSignatureValidation(): void
    {
        $validator = $this->createValidator();

        $validator->validate($this->tamperSignatureValue(
            $this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256)
        ));

        $this->assertFalse($validator::$isValid);
        $this->assertStringContainsString('Invalid signature', $validator->errorMessage());
    }

    public function testMissingSignatureAlgorithmFailsBeforeVerification(): void
    {
        $validator = $this->createValidator();

        $validator->validate($this->removeSignatureMethodAlgorithm(
            $this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256)
        ));

        $this->assertFalse($validator::$isValid);
        $this->assertStringContainsString('Unable to determine signature key algorithm', $validator->errorMessage());
    }

    public function testSignatureFromDifferentKeyFails(): void
    {
        $validator = $this->createValidator();
        $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($otherKey);
        $this->assertTrue(openssl_pkey_export($otherKey, $otherKeyPem));
        $this->assertNotFalse(file_put_contents($this->privateKeyFilePath, $otherKeyPem));

        $signedXml = $this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256);

        $validator->validate($signedXml);

        $this->assertFalse($validator::$isValid);
        $this->assertStringContainsString('Invalid signature', $validator->errorMessage());
    }

    public function testMalformedSignatureValueFailsWithoutEscapingException(): void
    {
        $validator = $this->createValidator();
        $doc = new DOMDocument();
        $doc->loadXML($this->createSignedXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256));
        $doc->getElementsByTagName('SignatureValue')->item(0)->nodeValue = 'not-valid-base64!';

        $validator->validate($doc->saveXML());

        $this->assertFalse($validator::$isValid);
    }

    public function testEmbeddedCertificateCannotReplacePinnedCertificate(): void
    {
        $validator = $this->createValidator();
        $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($otherKey);
        $this->assertTrue(openssl_pkey_export($otherKey, $otherKeyPem));
        $this->assertNotFalse(file_put_contents($this->privateKeyFilePath, $otherKeyPem));

        $csr = openssl_csr_new(['commonName' => 'untrusted-webhook.test'], $otherKey);
        $this->assertNotFalse($csr);
        $otherCertificate = openssl_csr_sign($csr, null, $otherKey, 1);
        $this->assertNotFalse($otherCertificate);
        $this->assertTrue(openssl_x509_export($otherCertificate, $otherCertificatePem));

        $validator->validate($this->createSignedXml(
            XMLSecurityKey::RSA_SHA256,
            XMLSecurityDSig::SHA256,
            $otherCertificatePem
        ));

        $this->assertFalse($validator::$isValid);
        $this->assertStringContainsString('Invalid signature', $validator->errorMessage());
    }

    public function testTestAndAcceptanceEnvironmentsUse2026CertificateFromAnnouncedCutover(): void
    {
        $this->assertSame(
            'webhook_bluem_nl_20250717.pem',
            $this->createCutoverValidator('test', '2026-07-16 12:59:00')->selectedCertificateFile()
        );
        $this->assertSame(
            'webhook_bluem_nl_20260716.pem',
            $this->createCutoverValidator('test', '2026-07-16 13:00:00')->selectedCertificateFile()
        );
        $this->assertSame(
            'webhook_bluem_nl_20260716.pem',
            $this->createCutoverValidator('acc', '2026-07-16 13:00:00')->selectedCertificateFile()
        );
    }

    public function testProductionEnvironmentUses2026CertificateFromAnnouncedCutover(): void
    {
        $this->assertSame(
            'webhook_bluem_nl_20250717.pem',
            $this->createCutoverValidator('prod', '2026-07-20 08:59:00')->selectedCertificateFile()
        );
        $this->assertSame(
            'webhook_bluem_nl_20260716.pem',
            $this->createCutoverValidator('prod', '2026-07-20 09:00:00')->selectedCertificateFile()
        );
    }

    private function createTemporaryCertificate(): void
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        $this->assertNotFalse($privateKey);
        $this->assertTrue(openssl_pkey_export($privateKey, $privateKeyPem));

        $csr = openssl_csr_new([
            'commonName' => 'webhook-signature-validation.test',
        ], $privateKey);
        $this->assertNotFalse($csr);

        $certificate = openssl_csr_sign($csr, null, $privateKey, 1);
        $this->assertNotFalse($certificate);
        $this->assertTrue(openssl_x509_export($certificate, $certificatePem));

        $this->privateKeyFilePath = tempnam(sys_get_temp_dir(), 'bluem-private-key-');
        $this->certificateFilePath = tempnam(sys_get_temp_dir(), 'bluem-certificate-');

        $this->assertIsString($this->privateKeyFilePath);
        $this->assertIsString($this->certificateFilePath);
        $this->assertNotFalse(file_put_contents($this->privateKeyFilePath, $privateKeyPem));
        $this->assertNotFalse(file_put_contents($this->certificateFilePath, $certificatePem));
    }

    private function createSignedXml(
        string $signatureAlgorithm,
        string $digestAlgorithm,
        ?string $embeddedCertificate = null
    ): string {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadXML('<Envelope><Payload><Status>valid</Status></Payload></Envelope>');

        $signature = new XMLSecurityDSig();
        $signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
        $signature->addReference(
            $doc,
            $digestAlgorithm,
            ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N],
            ['force_uri' => true]
        );

        $privateKey = new XMLSecurityKey($signatureAlgorithm, ['type' => 'private']);
        $privateKey->loadKey($this->privateKeyFilePath, true);

        $signature->sign($privateKey);
        if ($embeddedCertificate !== null) {
            $signature->add509Cert($embeddedCertificate);
        }
        $signature->appendSignature($doc->documentElement);

        return $doc->saveXML();
    }

    private function tamperSignatureValue(string $signedXml): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($signedXml);

        $signatureValue = $doc->getElementsByTagName('SignatureValue')->item(0);
        $encodedSignature = $signatureValue->nodeValue;
        $replacement = $encodedSignature[0] === 'A' ? 'B' : 'A';
        $signatureValue->nodeValue = $replacement . substr($encodedSignature, 1);

        return $doc->saveXML();
    }

    private function removeSignatureMethodAlgorithm(string $signedXml): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($signedXml);

        $signatureMethod = $doc->getElementsByTagName('SignatureMethod')->item(0);
        $signatureMethod->removeAttribute('Algorithm');

        return $doc->saveXML();
    }

    private function createValidator(): WebhookSignatureValidation
    {
        return new class ('test', $this->certificateFilePath) extends WebhookSignatureValidation {
            public function __construct(string $env, private string $certificateFilePath)
            {
                parent::__construct($env);
            }

            protected function getPublicKeyFilePath(): string
            {
                return $this->certificateFilePath;
            }
        };
    }

    private function createCutoverValidator(string $env, string $dateTime): object
    {
        return new class ($env, $dateTime) extends WebhookSignatureValidation {
            public function __construct(string $env, private string $dateTime)
            {
                parent::__construct($env);
            }

            public function selectedCertificateFile(): string
            {
                return basename($this->getPublicKeyFilePath());
            }

            protected function getNow(): Now
            {
                return (new Now())->fromDate($this->dateTime);
            }
        };
    }

    private function resetWebhookValidatorState(): void
    {
        $isValid = new ReflectionProperty(WebhookValidator::class, 'isValid');
        $isValid->setValue(null, true);

        $errors = new ReflectionProperty(WebhookValidator::class, 'errors');
        $errors->setValue(null, []);
    }
}
