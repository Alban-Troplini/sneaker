<?php

namespace Tests\Feature\Server;

use App\Support\Server\ShopCertificate;
use Tests\Concerns\UsesServerFolders;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use UsesServerFolders;

    public function test_the_authority_signs_the_server_and_a_renewal_keeps_the_same_authority()
    {
        $folder = $this->server.'/certificati';
        $arguments = ['folder' => $folder, 'address' => ['192.168.1.10']];

        $this->artisan('app:certificate', $arguments)
            ->expectsQuestion('Password dell\'autorità', 'una-password-lunga')
            ->expectsQuestion('Ripetila', 'una-password-lunga')
            ->assertSuccessful();

        $authority = (string) file_get_contents("{$folder}/".ShopCertificate::AUTHORITY);
        $first = (string) file_get_contents("{$folder}/".ShopCertificate::CERTIFICATE);
        $this->assertSame(1, openssl_x509_verify($first, $authority));
        $this->assertSame('IP Address:192.168.1.10', openssl_x509_parse($first)['extensions']['subjectAltName'] ?? null);
        $this->assertStringContainsString('ENCRYPTED', (string) file_get_contents("{$folder}/".ShopCertificate::AUTHORITY_KEY));

        $this->artisan('app:certificate', $arguments)->expectsQuestion('Password dell\'autorità', 'sbagliata')->assertFailed();
        $this->assertSame($first, file_get_contents("{$folder}/".ShopCertificate::CERTIFICATE));

        $this->artisan('app:certificate', $arguments)->expectsQuestion('Password dell\'autorità', 'una-password-lunga')->assertSuccessful();
        $this->assertSame($authority, file_get_contents("{$folder}/".ShopCertificate::AUTHORITY));
        $this->assertNotSame($first, file_get_contents("{$folder}/".ShopCertificate::CERTIFICATE));

        // La chiave dell'autorità sta altrove: senza, lo si dice.
        unlink("{$folder}/".ShopCertificate::AUTHORITY_KEY);
        $this->artisan('app:certificate', $arguments)->expectsOutputToContain('chiavetta')->assertFailed();
    }

    public function test_it_refuses_addresses_of_the_internet()
    {
        foreach (['8.8.8.8', 'www.esempio.it', '172.40.0.1'] as $address) {
            $this->artisan('app:certificate', ['folder' => $this->server.'/certificati', 'address' => [$address]])->assertFailed();
        }

        $this->assertDirectoryDoesNotExist($this->server.'/certificati');
    }
}
