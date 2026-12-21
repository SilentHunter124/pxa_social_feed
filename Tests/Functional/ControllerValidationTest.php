<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Domain\Model\Token;
use Pixelant\PxaSocialFeed\Domain\Repository\ConfigurationRepository;
use Psr\Http\Message\ResponseInterface;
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
        $response = $this->submit($action, $argument);

        self::assertSame($valid ? 302 : 400, $response->getStatusCode(), (string)$response->getBody());
        if (!$valid) {
            self::assertStringContainsString('Validation failed', (string)$response->getBody());
        }
    }

    #[Test]
    public function deletingConfigurationWithPostsKeepsConfigurationAndAllPosts(): void
    {
        $this->createFeedFixtures();
        $response = $this->submit('deleteConfiguration', 'configuration');

        self::assertSame(302, $response->getStatusCode());
        $db = $this->get(ConnectionPool::class)->getConnectionForTable('tx_pxasocialfeed_domain_model_feed');
        self::assertSame([1, 2], array_map('intval', $db->fetchFirstColumn('SELECT uid FROM tx_pxasocialfeed_domain_model_configuration WHERE deleted = 0')));
        self::assertSame([1, 2, 3], array_map('intval', $db->fetchFirstColumn('SELECT uid FROM tx_pxasocialfeed_domain_model_feed WHERE deleted = 0')));
    }

    #[Test]
    public function emptyConfigurationCanStillBeDeleted(): void
    {
        $this->createFeedFixtures();
        $db = $this->get(ConnectionPool::class)->getConnectionForTable('tx_pxasocialfeed_domain_model_feed');
        $db->update('tx_pxasocialfeed_domain_model_feed', ['deleted' => 1], ['configuration' => 1]);
        self::assertSame(302, $this->submit('deleteConfiguration', 'configuration')->getStatusCode());
        self::assertSame([2], array_map('intval', $db->fetchFirstColumn('SELECT uid FROM tx_pxasocialfeed_domain_model_configuration WHERE deleted = 0')));
    }

    #[Test]
    public function changingStorageMovesOnlyTheSelectedConfigurationsPosts(): void
    {
        $this->createFeedFixtures();
        // The form normally changes the managed object during property mapping.
        $configuration = $this->get(ConfigurationRepository::class)->findByUid(1);
        $configuration->setStorage(2);
        $response = $this->submit('updateConfiguration', 'configuration');

        self::assertSame(302, $response->getStatusCode());
        $db = $this->get(ConnectionPool::class)->getConnectionForTable('tx_pxasocialfeed_domain_model_feed');
        self::assertSame([2, 2, 1], array_map('intval', $db->fetchFirstColumn('SELECT pid FROM tx_pxasocialfeed_domain_model_feed WHERE deleted = 0 ORDER BY uid')));
    }

    private function createFeedFixtures(): void
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'admin', 'admin' => 1]);
        $this->setUpBackendUser(1);
        $configs = 'tx_pxasocialfeed_domain_model_configuration';
        $feeds = 'tx_pxasocialfeed_domain_model_feed';
        $db = $pool->getConnectionForTable($configs);
        foreach ([1, 2] as $uid) {
            $db->insert($configs, ['uid' => $uid, 'name' => 'Source ' . $uid, 'image_size' => '800x600', 'max_items' => 10, 'storage' => 1, 'social_id' => 'fixture']);
        }
        foreach ([[1, 1, 0], [2, 1, 1], [3, 2, 0]] as [$uid, $configuration, $hidden]) {
            $db->insert($feeds, ['uid' => $uid, 'pid' => 1, 'configuration' => $configuration, 'hidden' => $hidden, 'message' => 'Fixture', 'image' => '', 'small_image' => '']);
        }
    }

    private function submit(string $action, string $argument): ResponseInterface
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $module = $this->get(ModuleProvider::class)->getModule('tools_pxasocialfeed');
        $request = (new ServerRequest('https://example.test/typo3/module/tools/PxaSocialFeedPxasocialfeed', 'POST'))
            ->withParsedBody([$argument => 1])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route('/module/tools/PxaSocialFeedPxasocialfeed', ['packageName' => 'pixelant/pxa-social-feed', '_identifier' => 'tools_pxasocialfeed', 'controller' => 'Administration', 'action' => $action]))
            ->withAttribute('language', $GLOBALS['LANG']);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        return $this->get(Bootstrap::class)->handleBackendRequest($request);
    }
}
