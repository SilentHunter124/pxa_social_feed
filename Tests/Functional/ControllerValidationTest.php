<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Domain\Model\Token;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Extbase\Core\Bootstrap;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ControllerValidationTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'scheduler', 'install'];
    protected array $testExtensionsToLoad = ['pixelant/pxa-social-feed'];
    protected array $configurationToUseInTestInstance = ['EXTENSIONS' => ['pxa_social_feed' => ['editorRestriction' => false]]];

    public static function submissions(): array
    {
        return [
            'invalid token' => ['updateToken', 'tokenToEdit', false],
            'valid token' => ['updateToken', 'tokenToEdit', true],
            'invalid configuration' => ['updateConfiguration', 'configuration', false],
            'valid configuration' => ['updateConfiguration', 'configuration', true],
        ];
    }

    #[Test]
    #[DataProvider('submissions')]
    public function savingUsesTheCustomValidator(string $action, string $argument, bool $valid): void
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'admin', 'admin' => 1]);
        $this->setUpBackendUser(1);
        if ($argument === 'tokenToEdit') {
            $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_token')->insert(
                'tx_pxasocialfeed_domain_model_token',
                ['uid' => 1, 'type' => Token::YOUTUBE, 'api_key' => $valid ? 'fixture-key' : ''],
            );
        } else {
            $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_configuration')->insert(
                'tx_pxasocialfeed_domain_model_configuration',
                ['uid' => 1, 'name' => $valid ? 'Fixture' : '', 'image_size' => '800x600', 'max_items' => 10, 'storage' => 1, 'social_id' => 'fixture'],
            );
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $module = $this->get(ModuleProvider::class)->getModule('tools_pxasocialfeed');
        $request = (new ServerRequest('https://example.test/typo3/module/tools/PxaSocialFeedPxasocialfeed', 'POST'))
            ->withParsedBody([$argument => 1])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route('/module/tools/PxaSocialFeedPxasocialfeed', ['packageName' => 'pixelant/pxa-social-feed', '_identifier' => 'tools_pxasocialfeed', 'controller' => 'Administration', 'action' => $action]))
            ->withAttribute('language', $GLOBALS['LANG']);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $response = $this->get(Bootstrap::class)->handleBackendRequest($request);

        self::assertSame($valid ? 302 : 400, $response->getStatusCode(), (string)$response->getBody());
        if (!$valid) {
            self::assertStringContainsString('Validation failed', (string)$response->getBody());
        }
    }
}
