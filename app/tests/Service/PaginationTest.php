<?php

namespace App\Tests\Service;

use App\Service\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaginationTest extends TestCase
{
    public function testPageParDefautEtPageValide(): void
    {
        $pagination = new Pagination();

        $this->assertSame(1, $pagination->lirePage(Request::create('/clotures')));
        $this->assertSame(3, $pagination->lirePage(Request::create('/clotures?page=3')));
    }

    public static function pagesInvalides(): array
    {
        return [['0'], ['-1'], ['abc'], ['2.5'], ['9999999']];
    }

    #[DataProvider('pagesInvalides')]
    public function testPageInvalideDonneUne404(string $page): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new Pagination())->lirePage(Request::create('/clotures?page=' . $page));
    }

    public function testNombreDePages(): void
    {
        $pagination = new Pagination();

        $this->assertSame(1, $pagination->nombrePages(1, 0));
        $this->assertSame(1, $pagination->nombrePages(1, 30));
        $this->assertSame(21, $pagination->nombrePages(21, 619));
    }

    public function testPageAuDelaDeLaDerniere(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new Pagination())->nombrePages(22, 619);
    }
}
