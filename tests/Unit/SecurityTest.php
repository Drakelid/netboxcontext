<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxConfigurationException;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use LibreNMS\Plugins\NetBoxContext\Support\Redactor;
use PHPUnit\Framework\TestCase;

/**
 * The rules that keep the API token out of logs and pages, and keep the HTTP
 * client pointed at the configured NetBox and nowhere else.
 */
class SecurityTest extends TestCase
{
    public function test_it_redacts_a_known_token_anywhere_in_a_message(): void
    {
        $token = 'abcdef0123456789abcdef0123456789';
        $message = "cURL error 7 while requesting https://netbox.example/api/ with token $token";

        $scrubbed = Redactor::scrub($message, [$token]);

        $this->assertStringNotContainsString($token, $scrubbed);
        $this->assertStringContainsString('[redacted]', $scrubbed);
    }

    public function test_it_redacts_authorization_headers_even_without_knowing_the_token(): void
    {
        $scrubbed = Redactor::scrub('Request headers: Authorization: Token s3cr3tt0ken0000, Accept: application/json');

        $this->assertStringNotContainsString('s3cr3tt0ken0000', $scrubbed);
    }

    public function test_the_mask_never_reveals_part_of_the_token(): void
    {
        $mask = Redactor::mask('abcdef0123456789');

        $this->assertStringNotContainsString('abcdef', $mask);
        $this->assertStringContainsString('configured', $mask);
        $this->assertSame('not configured', Redactor::mask(null));
    }

    public function test_it_rejects_unsafe_url_schemes(): void
    {
        $this->expectException(NetBoxConfigurationException::class);
        NetBoxUrl::normalizeBase('file:///etc/passwd');
    }

    public function test_it_rejects_credentials_embedded_in_the_url(): void
    {
        $this->expectException(NetBoxConfigurationException::class);
        NetBoxUrl::normalizeBase('https://user:pass@netbox.example');
    }

    public function test_it_accepts_private_addresses_because_netbox_lives_on_the_management_network(): void
    {
        $this->assertSame('https://10.20.0.5:8443', NetBoxUrl::normalizeBase('https://10.20.0.5:8443/'));
    }

    public function test_it_normalises_the_base_url(): void
    {
        $this->assertSame('https://netbox.example', NetBoxUrl::normalizeBase('HTTPS://NetBox.Example/'));
        $this->assertSame('https://netbox.example/nb', NetBoxUrl::normalizeBase('https://netbox.example/nb/'));
    }

    public function test_it_detects_a_cross_host_redirect(): void
    {
        $base = 'https://netbox.example';

        $this->assertTrue(NetBoxUrl::sameHost($base, 'https://netbox.example/api/dcim/devices/'));
        $this->assertTrue(NetBoxUrl::sameHost($base, '/api/dcim/devices/'));
        $this->assertFalse(NetBoxUrl::sameHost($base, 'https://evil.example/api/'));
    }

    public function test_object_urls_are_built_only_from_the_base_and_a_numeric_id(): void
    {
        $this->assertSame(
            'https://netbox.example/dcim/devices/42/',
            NetBoxUrl::objectUrl('https://netbox.example', 'dcim/devices', 42),
        );

        // Anything that is not a plain id is refused rather than concatenated.
        $this->assertNull(NetBoxUrl::objectUrl('https://netbox.example', 'dcim/devices', '42/../../evil'));
        $this->assertNull(NetBoxUrl::objectUrl(null, 'dcim/devices', 42));
    }
}
