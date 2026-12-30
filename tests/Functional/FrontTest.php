<?php

namespace App\Tests\Functional;

use App\Repository\AlbumRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The expected names and titles come from App\Tests\Fixtures\TestFixtures.
 */
class FrontTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[DataProvider('providePages')]
    public function testPageIsSuccessful(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function providePages(): iterable
    {
        yield 'home' => ['/'];
        yield 'guests' => ['/guests'];
        yield 'portfolio' => ['/portfolio'];
        yield 'about' => ['/about'];
        yield 'login' => ['/login'];
    }

    #[DataProvider('provideMenuLinks')]
    public function testMenuLinkOpensThePage(string $label, string $path, string $selector, string $text): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->click($crawler->filter('header')->selectLink($label)->link());

        self::assertResponseIsSuccessful();
        self::assertSame($path, $this->client->getRequest()->getPathInfo());
        self::assertSelectorTextSame($selector, $text);
    }

    public static function provideMenuLinks(): iterable
    {
        yield 'logo' => ['Ina Zaoui', '/', 'h2', 'Photographe'];
        yield 'guests' => ['Invités', '/guests', 'main h3', 'Invités'];
        yield 'portfolio' => ['Portfolio', '/portfolio', 'main h3', 'Portfolio'];
        yield 'about' => ['Qui suis-je ?', '/about', 'h2', 'Qui suis-je ?'];
        yield 'login' => ['Connexion', '/login', 'button[type="submit"]', 'Connexion'];
    }

    public function testHomeLinksToThePortfolio(): void
    {
        $this->client->request('GET', '/');
        $this->client->clickLink('découvrir');

        self::assertResponseIsSuccessful();
        self::assertSame('/portfolio', $this->client->getRequest()->getPathInfo());
    }

    /**
     * Neither Ina nor "Invité bloqué" is in the list.
     */
    public function testGuestsPageListsTheActiveGuests(): void
    {
        $crawler = $this->client->request('GET', '/guests');

        $names = $crawler->filter('.guest h4')->each(
            static fn (Crawler $title): string => preg_replace('/ \(\d+\)$/', '', $title->text())
        );
        self::assertEqualsCanonicalizing(
            ['Invité 1', 'Invité 2', 'Invité 3', 'Invité 4', 'Invité sans média'],
            $names,
        );
    }

    public function testGuestsPageShowsTheMediaCount(): void
    {
        $this->client->request('GET', '/guests');

        self::assertAnySelectorTextSame('.guest h4', 'Invité 3 (2)');
        self::assertAnySelectorTextSame('.guest h4', 'Invité sans média (0)');
    }

    public function testGuestPageShowsTheGuestAndTheirMedia(): void
    {
        $crawler = $this->client->request('GET', '/guests');
        $guest = $crawler->filter('.guest')->reduce(
            static fn (Crawler $row): bool => str_starts_with($row->filter('h4')->text(), 'Invité 3 ')
        );
        $crawler = $this->client->click($guest->selectLink('découvrir')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h3', 'Invité 3');
        self::assertSelectorTextSame('main p', 'Description de l\'invité 3.');
        self::assertEqualsCanonicalizing(['Invité 3 - photo 1', 'Invité 3 - photo 2'], $this->mediaTitles($crawler));
        $this->assertImagesExist($crawler);
    }

    public function testGuestPageWithoutMedia(): void
    {
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'sans-media@example.com']);

        $this->client->request('GET', '/guest/'.$guest->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h3', 'Invité sans média');
        self::assertSelectorNotExists('.media');
    }

    public function testBlockedGuestPageIsNotFound(): void
    {
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'bloque@example.com']);

        $this->client->request('GET', '/guest/'.$guest->getId());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownGuestPageIsNotFound(): void
    {
        $this->client->request('GET', '/guest/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownAlbumPageIsNotFound(): void
    {
        $this->client->request('GET', '/portfolio/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPortfolioShowsAllTheMediaOfIna(): void
    {
        $crawler = $this->client->request('GET', '/portfolio');

        self::assertSelectorTextSame('main .btn.active', 'Toutes');
        self::assertEqualsCanonicalizing(
            ['Paysages 1', 'Paysages 2', 'Portraits 1', 'Hors album'],
            $this->mediaTitles($crawler),
        );
        $this->assertImagesExist($crawler);
    }

    public function testPortfolioHasOneFilterPerAlbum(): void
    {
        $crawler = $this->client->request('GET', '/portfolio');

        self::assertEqualsCanonicalizing(
            ['Toutes', 'Paysages', 'Portraits', 'Album vide'],
            $crawler->filter('main .btn')->each(static fn (Crawler $link): string => $link->text()),
        );
    }

    /**
     * @param string[] $titles
     */
    #[DataProvider('provideAlbums')]
    public function testAlbumFilterShowsTheVisibleMediaOfTheAlbum(string $album, array $titles): void
    {
        $this->client->request('GET', '/portfolio');
        $crawler = $this->client->clickLink($album);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'main .btn.active');
        self::assertSelectorTextSame('main .btn.active', $album);
        self::assertEqualsCanonicalizing($titles, $this->mediaTitles($crawler));
    }

    public static function provideAlbums(): iterable
    {
        yield 'media of Ina' => ['Paysages', ['Paysages 1', 'Paysages 2']];
        yield 'media of Ina and of a guest, without the blocked guest' => ['Portraits', ['Portraits 1', 'Invité 3 - photo 2']];
        yield 'empty album' => ['Album vide', []];
    }

    public function testPortfolioGoesBackToAllTheMedia(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Album vide']);

        $this->client->request('GET', '/portfolio/'.$album->getId());
        $this->client->clickLink('Toutes');

        self::assertSelectorTextSame('main .btn.active', 'Toutes');
        self::assertSelectorCount(4, '.media');
    }

    /**
     * @return string[]
     */
    private function mediaTitles(Crawler $crawler): array
    {
        return $crawler->filter('.media img')->extract(['alt']);
    }

    private function assertImagesExist(Crawler $crawler): void
    {
        $publicDir = static::getContainer()->getParameter('kernel.project_dir').'/public';

        foreach ($crawler->filter('.media img')->extract(['src']) as $src) {
            self::assertFileExists($publicDir.$src);
        }
    }
}
