<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Controller\AdministrationController;
use Pixelant\PxaSocialFeed\Domain\Model\Token;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Exception\NoAccessibleModuleException;
use TYPO3\CMS\Backend\Middleware\BackendModuleValidator;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Module\ModuleRegistry;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Sidebar\ModuleMenuSidebarComponent;
use TYPO3\CMS\Backend\Sidebar\SidebarComponentContext;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Extbase\Core\Bootstrap;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendModuleNavigationTest extends FunctionalTestCase
{
    private const MODULE = 'tools_pxasocialfeed';
    private const PATH = '/module/tools/PxaSocialFeedPxasocialfeed';
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'scheduler', 'install'];
    protected array $testExtensionsToLoad = ['pixelant/pxa-social-feed'];
    protected array $configurationToUseInTestInstance = ['SYS' => ['systemMaintainers' => [99]]];

    public static function usersAndLanguages(): array
    {
        $cases = [];
        foreach (['admin' => [1, true, true], 'maintainer' => [99, true, true], 'granted editor' => [2, false, true], 'denied editor' => [3, false, false]] as $role => [$uid, $admin, $grant]) {
            foreach (['en', 'de'] as $language) {
                foreach ([false, true] as $records) {
                    $cases[$role . '/' . $language . '/' . ($records ? 'existing' : 'empty')] = [$uid, $admin, $grant, $language, $records];
                }
            }
        }
        return $cases;
    }

    #[Test]
    #[DataProvider('usersAndLanguages')]
    public function navigationMatchesExplicitAccessWithoutDependingOnRecords(int $uid, bool $admin, bool $grant, string $language, bool $records): void
    {
        $user = $this->createUser($uid, $admin, $grant, $language, $records);
        $provider = $this->get(ModuleProvider::class);
        $registry = $this->registry();
        self::assertTrue($registry->hasModule(self::MODULE));
        $module = $registry->getModule(self::MODULE);
        self::assertSame($this->isV14() ? 'admin' : 'tools', $module->getParentIdentifier());
        self::assertSame('*', $module->getWorkspaceAccess());
        self::assertSame(0, $user->workspace);
        self::assertSame($uid === 99, $user->isSystemMaintainer());

        $allowed = $admin || $grant;
        $menuContains = in_array(self::MODULE, $this->menuIdentifiers($provider->getModulesForModuleMenu($user)), true);
        $html = $this->isV14() ? $this->renderSidebar($user) : '';
        $links = $this->menuLinks($html);
        $trace = [
            'registry' => true,
            'parent' => $module->getParentIdentifier(),
            'access' => $module->getAccess(),
            'workspace' => $user->workspace,
            'admin' => $user->isAdmin(),
            'systemMaintainer' => $user->isSystemMaintainer(),
            'accessGranted' => $provider->accessGranted(self::MODULE, $user),
            'moduleForUser' => $provider->getModule(self::MODULE, $user) !== null,
            'moduleMenu' => $menuContains,
            'renderedMenuLinks' => count($links),
        ];
        if ($this->isV14()) {
            $gates = (new \ReflectionProperty($provider, 'gateRegistry'))->getValue($provider);
            $trace['configuredGateExists'] = $gates->has($module->getAccess());
        }
        $message = json_encode($trace, JSON_THROW_ON_ERROR);
        self::assertSame($allowed, $provider->accessGranted(self::MODULE, $user), $message);
        self::assertSame($allowed, $provider->getModule(self::MODULE, $user) !== null, $message);
        self::assertSame($allowed, $menuContains, $message);
        if ($this->isV14()) {
            self::assertCount($allowed ? 1 : 0, $links, $message);
            if ($allowed) {
                $link = $links[0];
                self::assertSame('a', $link->tagName);
                self::assertSame('Social Feed', $link->getAttribute('title'));
                self::assertSame((string)$this->get(UriBuilder::class)->buildUriFromRoute(self::MODULE), $link->getAttribute('href'));
                self::assertStringContainsString(self::PATH, rawurldecode($link->getAttribute('href')));
                self::assertStringContainsString('ext-pxasocialfeed-module', $html);
            }
        }
        if ($allowed) {
            self::assertArrayHasKey(self::MODULE, $provider->getUserModules());
        }
    }

    public static function hiddenModules(): array
    {
        return ['EN target' => ['en', self::MODULE], 'DE target' => ['de', self::MODULE], 'EN parent' => ['en', 'parent'], 'DE parent' => ['de', 'parent']];
    }

    #[Test]
    #[DataProvider('hiddenModules')]
    public function explicitUserTsConfigHidingIsStillRespected(string $language, string $hidden): void
    {
        $parent = $this->isV14() ? 'admin' : 'tools';
        $user = $this->createUser(1, true, true, $language, false, 'options.hideModules = ' . ($hidden === 'parent' ? $parent : $hidden));
        $provider = $this->get(ModuleProvider::class);
        self::assertTrue($provider->accessGranted(self::MODULE, $user));
        self::assertNotContains(self::MODULE, $this->menuIdentifiers($provider->getModulesForModuleMenu($user)));
        if ($this->isV14()) {
            self::assertCount(0, $this->menuLinks($this->renderSidebar($user)));
        }
    }

    public static function managementCases(): array
    {
        $cases = [];
        foreach (self::usersAndLanguages() as $name => $arguments) {
            foreach (['index', 'editToken', 'editConfiguration'] as $action) {
                $cases[$name . '/' . $action] = [...$arguments, $action];
            }
        }
        return $cases;
    }

    #[Test]
    #[DataProvider('managementCases')]
    public function managementViewsPassThroughTheCorePermissionCheck(int $uid, bool $admin, bool $grant, string $language, bool $records, string $action): void
    {
        $user = $this->createUser($uid, $admin, $grant, $language, $records);
        $allowed = $admin || $grant;
        $module = $this->registry()->getModule(self::MODULE);
        self::assertContains($action, $module->getControllerActions()[AdministrationController::class]['actions']);
        $routeOptions = $module->getDefaultRouteOptions()['Administration_' . $action];
        self::assertSame(Bootstrap::class . '::handleBackendRequest', $routeOptions['target']);
        $routeOptions['_identifier'] = self::MODULE . '.Administration_' . $action;
        $arguments = [];
        if ($action === 'editToken') {
            $arguments = $records ? ['tokenToEdit' => 1] : ['type' => Token::YOUTUBE];
        } elseif ($action === 'editConfiguration' && $records) {
            $arguments = ['configuration' => 1];
        }
        $request = (new ServerRequest('https://example.test/typo3' . self::PATH))
            ->withQueryParams($arguments)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route(self::PATH . '/' . $routeOptions['path'], $routeOptions))
            ->withAttribute('language', $GLOBALS['LANG']);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $handler = $this->createMock(RequestHandlerInterface::class);
        if ($allowed) {
            $handler->expects($this->once())->method('handle')->willReturnCallback(
                fn(ServerRequestInterface $acceptedRequest) => $this->get(Bootstrap::class)->handleBackendRequest($acceptedRequest),
            );
        } else {
            $handler->expects($this->never())->method('handle');
        }
        try {
            $response = $this->get(BackendModuleValidator::class)->process($request, $handler);
        } catch (NoAccessibleModuleException $exception) {
            self::assertFalse($allowed, $exception->getMessage());
            return;
        }
        if (!$allowed) {
            self::assertContains($response->getStatusCode(), [302, 403]);
            self::assertStringNotContainsString(self::PATH, rawurldecode($response->getHeaderLine('Location')));
            return;
        }
        self::assertSame(200, $response->getStatusCode());
        $html = (string)$response->getBody();
        $expected = ['index' => 'id="tokens-confs"', 'editToken' => 'tokenToEdit', 'editConfiguration' => $records ? 'feeds-storage-input' : 'No tokens were found'];
        self::assertStringContainsString($expected[$action], $html);
        if ($action === 'editConfiguration' && $records) {
            self::assertMatchesRegularExpression('/data-browser-url="[^"]+"/', $html);
            self::assertStringContainsString('data-identifier="browse-feeds-storage"', $html);
            self::assertStringContainsString('social-feed-administration-module.js', $html);
        }
        if ($action === 'index') {
            self::assertStringNotContainsString('fixture-navigation-key', $html);
        }
    }

    private function createUser(int $uid, bool $admin, bool $grant, string $language, bool $records, string $tsConfig = ''): BackendUserAuthentication
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable('be_groups')->insert('be_groups', ['uid' => 7, 'pid' => 0, 'title' => 'Fixture editors', 'groupMods' => $grant ? self::MODULE : '']);
        $pool->getConnectionForTable('be_users')->insert('be_users', ['uid' => $uid, 'pid' => 0, 'username' => 'fixture-' . $uid, 'admin' => (int)$admin, 'usergroup' => '7', 'TSconfig' => $tsConfig]);
        $user = $this->setUpBackendUser($uid);
        $user->workspace = 0;
        $user->uc['lang'] = $language === 'en' ? 'default' : $language;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create($user->uc['lang']);
        if ($records) {
            $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_token')->insert('tx_pxasocialfeed_domain_model_token', ['uid' => 1, 'name' => 'Fixture token', 'type' => Token::YOUTUBE, 'api_key' => 'fixture-navigation-key', 'be_group' => '7']);
            $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_configuration')->insert('tx_pxasocialfeed_domain_model_configuration', ['uid' => 1, 'name' => 'Fixture configuration', 'token' => 1, 'storage' => 1, 'social_id' => 'fixture-channel', 'be_group' => '7']);
            for ($contentUid = 1; $contentUid <= 4; ++$contentUid) {
                $pool->getConnectionForTable('tt_content')->insert('tt_content', ['uid' => $contentUid, 'pid' => 1, 'CType' => 'pxasocialfeed_showfeed']);
            }
        }
        return $user;
    }

    private function renderSidebar(BackendUserAuthentication $user): string
    {
        $request = (new ServerRequest('https://example.test/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/', ['packageName' => 'typo3/cms-backend', '_identifier' => 'main']))
            ->withAttribute('language', $GLOBALS['LANG']);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $component = new ModuleMenuSidebarComponent($this->get(ModuleProvider::class), $this->get(BackendViewFactory::class), $this->get(UriBuilder::class));
        return $component->getResult(new SidebarComponentContext($request, $user))->html;
    }

    /** @return list<\DOMElement> */
    private function menuLinks(string $html): array
    {
        if ($html === '') {
            return [];
        }
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $nodes = (new \DOMXPath($document))->query('//*[@data-modulemenu-identifier="' . self::MODULE . '" and @role="menuitem"]');
        return iterator_to_array($nodes);
    }

    private function menuIdentifiers(array $modules): array
    {
        $identifiers = [];
        foreach ($modules as $module) {
            $identifiers[] = $module->getIdentifier();
            $identifiers = array_merge($identifiers, $this->menuIdentifiers($module->getSubModules()));
        }
        return $identifiers;
    }

    private function registry(): ModuleRegistry
    {
        return (new \ReflectionProperty($this->get(ModuleProvider::class), 'moduleRegistry'))->getValue($this->get(ModuleProvider::class));
    }

    private function isV14(): bool
    {
        return (new Typo3Version())->getMajorVersion() >= 14;
    }
}
