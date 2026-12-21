<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Utility\OAuthCallbackUriBuilder;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class OAuthCallbackUriTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'scheduler', 'install'];
    protected array $testExtensionsToLoad = ['pixelant/pxa-social-feed'];

    public static function entryPoints(): array
    {
        return [
            'frontend root' => ['', false, 'example.test'],
            'backend root' => ['', true, 'example.test'],
            'frontend subdirectory and port' => ['/subdirectory', false, 'example.test:8443'],
            'backend subdirectory and port' => ['/subdirectory', true, 'example.test:8443'],
        ];
    }

    #[Test]
    #[DataProvider('entryPoints')]
    public function backendAndFrontendBuildTheSameCallback(string $prefix, bool $backend, string $host): void
    {
        $script = ($backend ? '/typo3' : '') . '/index.php';
        $request = new ServerRequest('https://' . $host . $prefix . $script, 'GET', 'php://input', [], [
            'HTTP_HOST' => $host,
            'HTTPS' => 'on',
            'SERVER_PORT' => str_contains($host, ':8443') ? '8443' : '443',
            'SCRIPT_NAME' => $prefix . $script,
            'PHP_SELF' => $prefix . $script,
            'SCRIPT_FILENAME' => Environment::getPublicPath() . $script,
            'REQUEST_URI' => $prefix . $script,
        ]);
        $request = $request->withAttribute('normalizedParams', new NormalizedParams(
            $request->getServerParams(),
            $GLOBALS['TYPO3_CONF_VARS']['SYS'],
            Environment::getPublicPath() . $script,
            Environment::getPublicPath(),
        ));
        self::assertSame(OAuthCallbackUriBuilder::build(7, $request), OAuthCallbackUriBuilder::build(98, $request));
        self::assertSame(
            'https://' . $host . $prefix . '/?eID=pxa_social_feed_fb_access_token',
            OAuthCallbackUriBuilder::build(7, $request),
        );
    }
}
