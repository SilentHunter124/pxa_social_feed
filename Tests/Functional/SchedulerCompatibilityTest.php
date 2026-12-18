<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Pixelant\PxaSocialFeed\Task\ImportTask;
use Pixelant\PxaSocialFeed\Task\ImportTaskAdditionalFieldProvider;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SchedulerCompatibilityTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'scheduler', 'install'];
    protected array $testExtensionsToLoad = ['pixelant/pxa-social-feed'];

    public static function parameterFormats(): array
    {
        return [
            'native CSV' => [['pxasocialfeed_configs' => '3,7', 'pxasocialfeed_run_all_configs' => 1, 'pxasocialfeed_receiver_email' => 'recipient@example.test', 'pxasocialfeed_sender_email' => 'sender@example.test']],
            'native array' => [['pxasocialfeed_configs' => ['3', '7'], 'pxasocialfeed_run_all_configs' => true, 'pxasocialfeed_receiver_email' => 'recipient@example.test', 'pxasocialfeed_sender_email' => 'sender@example.test']],
            'legacy parameters with empty native column defaults' => [['configurations' => ['3', '7'], 'runAllConfigurations' => true, 'receiverEmail' => 'recipient@example.test', 'senderEmail' => 'sender@example.test', 'pxasocialfeed_configs' => null, 'pxasocialfeed_run_all_configs' => 0, 'pxasocialfeed_receiver_email' => '', 'pxasocialfeed_sender_email' => '']],
        ];
    }

    #[Test]
    #[DataProvider('parameterFormats')]
    public function schedulerParametersSurviveTheJsonRoundTrip(array $parameters): void
    {
        $task = new ImportTask();
        $task->setTaskParameters($parameters);
        $restored = new ImportTask();
        $restored->setTaskParameters(json_decode(json_encode($task->getTaskParameters(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame([3, 7], $restored->getConfigurations());
        self::assertTrue($restored->isRunAllConfigurations());
        self::assertSame('recipient@example.test', $restored->getReceiverEmail());
        self::assertSame('sender@example.test', $restored->getSenderEmail());
    }

    #[Test]
    public function schedulerRegistrationMatchesTheCoreVersion(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::assertSame(ImportTaskAdditionalFieldProvider::class, $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][ImportTask::class]['additionalFields']);
            return;
        }
        self::assertArrayNotHasKey(ImportTask::class, $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'] ?? []);
        $service = $this->get(\TYPO3\CMS\Scheduler\Service\TaskService::class);
        $type = $service->getTaskDetailsFromTaskType(ImportTask::class);
        self::assertTrue($type['isNativeTask']);
        $task = new ImportTask();
        $task->setConfigurations([3, 7]);
        $task->setRunAllConfigurations(true);
        $task->setReceiverEmail('recipient@example.test');
        $task->setSenderEmail('sender@example.test');
        $task->setExecution(\TYPO3\CMS\Scheduler\Execution::createSingleExecution(time() + 3600));
        $fields = $service->getFieldsForRecord($task);
        self::assertSame('3,7', $fields['pxasocialfeed_configs']);
        self::assertSame(1, $fields['pxasocialfeed_run_all_configs']);
        self::assertSame('recipient@example.test', $fields['pxasocialfeed_receiver_email']);
        self::assertSame('sender@example.test', $fields['pxasocialfeed_sender_email']);
        self::assertSame([], $fields['parameters']);
    }
}
