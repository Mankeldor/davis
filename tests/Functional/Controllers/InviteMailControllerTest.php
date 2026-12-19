<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controllers;

use App\Security\AdminUser;
use App\Services\InviteLogo;
use App\Tests\Functional\AdminPostTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class InviteMailControllerTest extends WebTestCase
{
    use AdminPostTrait;

    private const PAGE = '/dashboard/invitation-emails';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        static::getContainer()->get(InviteLogo::class)->remove();
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    private function adminClient(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(new AdminUser('admin', 'test'));

        return $client;
    }

    private static function png(int $width = 800, int $height = 200): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function upload(KernelBrowser $client, string $contents, string $name = 'logo.png'): void
    {
        $this->files[] = $path = (string) tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($path, $contents);
        $token = $this->getAdminCsrfToken($client);

        $client->request('POST', self::PAGE.'/logo', ['_token' => $token], ['logo' => new UploadedFile($path, $name, null, null, true)]);
    }

    public function testOnlyAdminsReachThePage(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PAGE);
        $this->assertResponseRedirects('/login');

        $client->request('POST', self::PAGE.'/logo');
        $this->assertResponseRedirects('/login');
    }

    public function testTheNavigationLinksToThePageAndItShowsAPreview(): void
    {
        $client = $this->adminClient();
        $client->request('GET', '/dashboard');
        $this->assertSelectorExists('a[href="'.self::PAGE.'"]');

        $crawler = $client->request('GET', self::PAGE);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Planning meeting', (string) $crawler->filter('iframe[sandbox]')->attr('srcdoc'));
        $this->assertSelectorNotExists('[data-post-href$="/logo/delete"]');
    }

    public function testAnUploadedLogoIsServedToEveryoneAndShownInTheEmails(): void
    {
        $client = $this->adminClient();
        $this->upload($client, self::png());
        $this->assertResponseRedirects(self::PAGE);

        $preview = (string) $client->request('GET', self::PAGE)->filter('iframe')->attr('srcdoc');
        $this->assertMatchesRegularExpression('~<img src="http://localhost/branding/logo\?v=[0-9a-f]{12}"[^>]* width="192" height="48"~', $preview);
        $this->assertSelectorExists('[data-post-href$="/logo/delete"]');

        $client->restart();
        $client->request('GET', '/branding/logo?v=0');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/png');
        $this->assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->assertSame([576, 144], \array_slice((array) getimagesize((string) static::getContainer()->get(InviteLogo::class)->path()), 0, 2));
    }

    public function testRemovingTheLogo(): void
    {
        $client = $this->adminClient();
        $this->upload($client, self::png());
        $this->postAdmin($client, self::PAGE.'/logo/delete');
        $this->assertResponseRedirects(self::PAGE);

        $client->request('GET', '/branding/logo');
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @dataProvider unusableFiles
     */
    public function testWhatIsNotAnImageIsRefusedAndTheOldLogoStays(string $contents, string $name): void
    {
        $client = $this->adminClient();
        $this->upload($client, self::png());
        $before = static::getContainer()->get(InviteLogo::class)->version();

        $this->upload($client, $contents, $name);
        $client->followRedirect();

        $this->assertSelectorTextContains('.toast.text-bg-danger', 'cannot be used as a logo');
        $this->assertSame($before, static::getContainer()->get(InviteLogo::class)->version());
    }

    public static function unusableFiles(): iterable
    {
        yield 'svg' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script></svg>', 'logo.svg'];
        yield 'html named png' => ['<html><body>no</body></html>', 'logo.png'];
        yield 'cut off' => [substr(self::png(), 0, 60), 'logo.png'];
        // Only the header says so: drawing an image of that size takes more memory than PHP
        // has by default, which is the reason the size is checked
        yield 'too many pixels' => [substr_replace(self::png(), pack('NN', 5000, 4000), 16, 8), 'logo.png'];
    }

    public function testAFileThatIsTooLargeIsRefused(): void
    {
        $client = $this->adminClient();
        $this->upload($client, self::png().str_repeat("\0", InviteLogo::MAX_BYTES));
        $client->followRedirect();

        $this->assertSelectorTextContains('.toast.text-bg-danger', 'cannot be used as a logo');
        $this->assertNull(static::getContainer()->get(InviteLogo::class)->path());
    }

    public function testChangesNeedTheToken(): void
    {
        $client = $this->adminClient();
        $client->request('POST', self::PAGE.'/logo');
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', self::PAGE.'/logo/delete');
        $this->assertResponseStatusCodeSame(403);
    }
}
