<?php

namespace Tests\Feature\Connector;

use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Services\LicenseDecision;
use App\Modules\Licensing\Services\LicenseSigner;
use App\Modules\Licensing\Services\LicenseVerifier;
use Database\Factories\LicenseFactory;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * GET /license — جلب أحدث ترخيص موقّع والتحقق منه محلياً
 * (خطة التنفيذ §8-M6، مواصفات البناء §7.5، بند قبول M4 المحلي).
 */
final class LicenseEndpointTest extends TestCase
{
    use SignsConnectorRequests;

    private const PATH = '/api/connector/v1/license';

    private Installation $installation;

    private InstallationCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
    }

    public function test_returns_signed_token_verifiable_locally(): void
    {
        /** @var License $license */
        $license = LicenseFactory::new()->active()->create(['installation_id' => $this->installation->id]);

        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $response = $this->get(self::PATH, $headers)
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.license.status', 'active')
            ->assertJsonPath('data.license.kid', $license->last_issued_token_kid);

        $data = $response->json('data');
        $this->assertNotEmpty($data['license']['token']);
        $this->assertNotEmpty($data['public_key']);
        $this->assertSame($data['license']['kid'], $license->last_issued_token_kid);

        // التحقق المحلي الكامل خارج SCC — نفس مسار Connector (LicenseVerifier)
        $decision = LicenseVerifier::verify(
            $data['license']['token'],
            hex2bin((string) $data['public_key']),
            null,
            $this->installation->uid,
        );

        $this->assertTrue($decision->isOperational());
        $this->assertSame(LicenseDecision::VALID, $decision->decision);
    }

    public function test_suspended_license_token_is_still_delivered_for_local_decision(): void
    {
        /** @var License $license */
        $license = LicenseFactory::new()->suspended()->create(['installation_id' => $this->installation->id]);
        LicenseSigner::sign($license);

        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $response = $this->get(self::PATH, $headers)->assertStatus(200);
        $token = $response->json('data.license.token');

        // المتحقق المحلي يفصل القرار — suspended يمنع التشغيل لدى Connector
        $decision = LicenseVerifier::verify(
            $token,
            hex2bin((string) $response->json('data.public_key')),
            null,
            $this->installation->uid,
        );

        $this->assertTrue($decision->signatureValid);
        $this->assertFalse($decision->isOperational()); // التعليق يمنع التشغيل محلياً
        $this->assertSame(LicenseDecision::SUSPENDED, $decision->decision);
    }

    public function test_expired_license_token_still_delivered_and_decided_locally(): void
    {
        /** @var License $license */
        $license = LicenseFactory::new()->expired()->create(['installation_id' => $this->installation->id]);
        LicenseSigner::sign($license);

        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $response = $this->get(self::PATH, $headers)->assertStatus(200);

        $decision = LicenseVerifier::verify(
            (string) $response->json('data.license.token'),
            hex2bin((string) $response->json('data.public_key')),
            null,
            $this->installation->uid,
        );

        $this->assertSame(LicenseDecision::EXPIRED, $decision->decision);
    }

    public function test_no_license_returns_license_expired(): void
    {
        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $this->get(self::PATH, $headers)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_draft_license_without_token_returns_license_expired(): void
    {
        LicenseFactory::new()->create(['installation_id' => $this->installation->id]); // draft بلا توقيع

        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $this->get(self::PATH, $headers)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_license_of_another_installation_is_never_returned(): void
    {
        LicenseFactory::new()->active()->create(); // ترخيص لتثبيت آخر

        $headers = $this->signedHeaders($this->credential, 'GET', self::PATH);

        $this->get(self::PATH, $headers)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }
}
