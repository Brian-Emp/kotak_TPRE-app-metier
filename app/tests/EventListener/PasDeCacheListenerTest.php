<?php

namespace App\Tests\EventListener;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

// test fonctionnel : la requête traverse tout le noyau, listener de session de Symfony compris
class PasDeCacheListenerTest extends WebTestCase
{
    public function testLesPagesNeSontPasGardeesParLeNavigateur(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testLApiNEstPasConcernee(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/produits');

        $this->assertResponseStatusCodeSame(401);
        $this->assertFalse($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
}
