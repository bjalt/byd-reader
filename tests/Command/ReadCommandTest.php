<?php

namespace App\Tests\Command;

use App\Command\ReadCommand;
use App\Byd\DataProvider;
use App\Mqtt\MqttHandler;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

class ReadCommandTest extends TestCase
{
    #[Test]
    public function constructorSetsPropertiesCorrectly(): void
    {
        // Create stubs for dependencies
        $dataProvider = $this->createStub(DataProvider::class);
        $mqttHandler = $this->createStub(MqttHandler::class);
        
        // Create command with valid parameters
        $command = new ReadCommand($dataProvider, $mqttHandler, true, 10);
        
        // Verify the class can be instantiated
        $this->assertInstanceOf(ReadCommand::class, $command);
    }

    #[Test]
    public function constructorWithInvalidInterval(): void
    {
        // Create stubs for dependencies
        $dataProvider = $this->createStub(DataProvider::class);
        $mqttHandler = $this->createStub(MqttHandler::class);
        
        // Create command with invalid interval
        $command = new ReadCommand($dataProvider, $mqttHandler, false, 0);
        
        // Verify the class can be instantiated
        $this->assertInstanceOf(ReadCommand::class, $command);
    }

    #[Test]
    #[RequiresPhpExtension('pcntl')]
    #[RequiresPhpExtension('posix')]
    public function sigtermEndsTheLoopWithoutWaitingOutTheInterval(): void
    {
        $dataProvider = $this->createMock(DataProvider::class);
        $dataProvider->expects($this->once())
            ->method('getData')
            ->willReturnCallback(static function (): array {
                // Delivered for real, through the Application's signal registry rather than a direct call.
                posix_kill(getmypid(), \SIGTERM);

                return ['error' => true];
            });
        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommand(new ReadCommand($dataProvider, $this->createStub(MqttHandler::class), false, 5));

        $start = hrtime(true);
        $exitCode = (new ApplicationTester($application))->run(['command' => 'app:read']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertLessThan(2.0, (hrtime(true) - $start) / 1e9, 'the 5 s sleep must be skipped');
    }

    #[Test]
    #[RequiresPhpExtension('pcntl')]
    public function subscribesToInterruptAndTerminate(): void
    {
        $command = new ReadCommand($this->createStub(DataProvider::class), $this->createStub(MqttHandler::class), false, 10);

        $this->assertSame([\SIGINT, \SIGTERM], $command->getSubscribedSignals());
    }

    #[Test]
    #[RequiresPhpExtension('pcntl')]
    public function aSecondSignalForcesTheExit(): void
    {
        $command = new ReadCommand($this->createStub(DataProvider::class), $this->createStub(MqttHandler::class), false, 10);

        $this->assertFalse($command->handleSignal(\SIGTERM), 'false keeps Symfony from exiting mid-cycle');
        $this->assertSame(143, $command->handleSignal(\SIGTERM));
    }
}
