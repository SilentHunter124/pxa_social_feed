<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Domain\Model\Token;
use Pixelant\PxaSocialFeed\Domain\Repository\ConfigurationRepository;
use Pixelant\PxaSocialFeed\Domain\Repository\FeedRepository;
use Pixelant\PxaSocialFeed\Feed\Source\FeedSourceInterface;
use Pixelant\PxaSocialFeed\Feed\Update\FeedUpdaterInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ImportDeduplicationTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'scheduler', 'install'];
    protected array $testExtensionsToLoad = ['pixelant/pxa-social-feed'];

    #[Test]
    #[DataProviderExternal(ImportTest::class, 'providers')]
    public function repeatedIdentifiersInOneResponseCreateOnlyOneRecord(string $factoryClass, int $type, array $payload): void
    {
        if ($type === Token::TWITTER_V2) {
            $payload['data'][] = $payload['data'][0];
        } else {
            $payload[] = $payload[0];
        }
        [$updater, $source] = $this->createImport($factoryClass, $type, $payload);
        $updater->update($source);
        $updater->persist();

        self::assertCount(1, $this->feedRows());
    }

    #[Test]
    #[DataProviderExternal(ImportTest::class, 'providers')]
    public function hiddenRecordsAreUpdatedInPlaceAndStayHidden(string $factoryClass, int $type, array $payload): void
    {
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(false, false));
        [$updater, $source] = $this->createImport($factoryClass, $type, $payload);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_pxasocialfeed_domain_model_feed')->insert(
            'tx_pxasocialfeed_domain_model_feed',
            ['uid' => 99, 'pid' => 1, 'external_identifier' => 'post-1', 'configuration' => 1, 'type' => $type, 'hidden' => 1, 'message' => 'Existing', 'image' => '', 'small_image' => ''],
        );
        self::assertCount(0, $this->get(FeedRepository::class)->findByConfigurations([1]));
        self::assertNull($this->get(FeedRepository::class)->findOneByExternalIdentifier('post-1', 1));

        $updater->update($source);
        $updater->persist();

        $rows = $this->feedRows();
        self::assertCount(1, $rows);
        self::assertSame(99, (int)$rows[0]['uid']);
        self::assertSame(1, (int)$rows[0]['hidden']);
        self::assertCount(0, $this->get(FeedRepository::class)->findByConfigurations([1]));
        self::assertNull($this->get(FeedRepository::class)->findOneByExternalIdentifier('post-1', 1));
    }

    #[Test]
    #[DataProviderExternal(ImportTest::class, 'providers')]
    public function identicalIdentifiersInDifferentStorageFoldersRemainSeparate(string $factoryClass, int $type, array $payload): void
    {
        [$updater, $firstSource] = $this->createImport($factoryClass, $type, $payload);
        [, $secondSource] = $this->createImport($factoryClass, $type, $payload, 2, 2);
        $updater->update($firstSource);
        $updater->update($secondSource);
        $updater->persist();

        $pids = array_map('intval', array_column($this->feedRows(), 'pid'));
        sort($pids);
        self::assertSame([1, 2], $pids);
    }

    /** @return array{FeedUpdaterInterface, FeedSourceInterface} */
    private function createImport(string $factoryClass, int $type, array $payload, int $configurationUid = 1, int $storage = 1): array
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_token')->insert(
            'tx_pxasocialfeed_domain_model_token',
            ['uid' => $configurationUid, 'type' => $type],
        );
        $pool->getConnectionForTable('tx_pxasocialfeed_domain_model_configuration')->insert(
            'tx_pxasocialfeed_domain_model_configuration',
            ['uid' => $configurationUid, 'name' => 'Fixture', 'token' => $configurationUid, 'storage' => $storage, 'social_id' => 'fixture'],
        );
        $configuration = $this->get(ConfigurationRepository::class)->findByUid($configurationUid);
        $source = self::createStub(FeedSourceInterface::class);
        $source->method('getConfiguration')->willReturn($configuration);
        $source->method('load')->willReturn($payload);

        return [GeneralUtility::makeInstance($factoryClass)->getFeedUpdater(), $source];
    }

    private function feedRows(): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_pxasocialfeed_domain_model_feed');
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('uid', 'pid', 'hidden')
            ->from('tx_pxasocialfeed_domain_model_feed')
            ->where($queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0)))
            ->executeQuery()->fetchAllAssociative();
    }
}
