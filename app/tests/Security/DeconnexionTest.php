<?php

namespace App\Tests\Security;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DeconnexionTest extends WebTestCase
{
    // jeton CSRF sans état : la valeur fixe « csrf-token », valable seulement si la requête vient du site lui-même
    private function deconnecter(KernelBrowser $client, string $origine): void
    {
        $client->request('POST', '/logout', ['_csrf_token' => 'csrf-token'], [], ['HTTP_SEC_FETCH_SITE' => $origine]);
    }

    public function testLaDeconnexionVideLesCookiesEtLeStockage(): void
    {
        $client = static::createClient();
        $this->deconnecter($client, 'same-origin');

        $this->assertResponseRedirects('/login');
        $this->assertResponseHeaderSame('Clear-Site-Data', '"cookies", "storage"');
        $this->assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    // un ancien lien GET vers /logout, sans jeton, est refusé et n'est pas retenu comme page de retour
    public function testLogoutNeDevientPasLaPageDeRetour(): void
    {
        $client = static::createClient();
        $client->request('GET', '/logout');

        $this->assertResponseStatusCodeSame(403);
        $this->assertFalse($client->getRequest()->getSession()->has('_security.main.target_path'));
    }

    // un autre site ne peut ni déconnecter l'utilisateur ni effacer ses cookies
    public function testUnAutreSiteNePeutPasDeconnecter(): void
    {
        $client = static::createClient();
        $this->deconnecter($client, 'cross-site');

        $this->assertResponseStatusCodeSame(403);
        $this->assertResponseNotHasHeader('Clear-Site-Data');
    }
}
