<?php

namespace App\Tests\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DeconnexionTest extends WebTestCase
{
    public function testLaDeconnexionVideLesCookiesEtLeStockage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/logout');

        $this->assertResponseRedirects('/login');
        $this->assertResponseHeaderSame('Clear-Site-Data', '"cookies", "storage"');
        $this->assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    // une session déjà expirée ne doit pas renvoyer sur /logout après la connexion suivante
    public function testLogoutNeDevientPasLaPageDeRetour(): void
    {
        $client = static::createClient();
        $client->request('GET', '/logout');

        $this->assertFalse($client->getRequest()->getSession()->has('_security.main.target_path'));
    }
}
