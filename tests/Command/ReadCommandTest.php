<?php

namespace App\Tests\Command;

use App\Command\ReadCommand;
use App\Byd\DataProvider;
use App\Mqtt\MqttHandler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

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
    public function stopSignalEndsTheLoopAfterTheCurrentCycle(): void
    {
        $command = null;
        $dataProvider = $this->createMock(DataProvider::class);
        $dataProvider->expects($this->once())
            ->method('getData')
            ->willReturnCallback(static function () use (&$command): array {
                // The signal arrives mid-cycle; the cycle still completes, then the loop ends.
                $command->handleSignal(\SIGTERM);

                return ['error' => true];
            });
        $command = new ReadCommand($dataProvider, $this->createStub(MqttHandler::class), false, 3600);

        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('Stopped', $tester->getDisplay());
    }

    #[Test]
    public function subscribesToInterruptAndTerminate(): void
    {
        $command = new ReadCommand(
            $this->createStub(DataProvider::class),
            $this->createStub(MqttHandler::class),
            false,
            10,
        );

        $this->assertSame([\SIGINT, \SIGTERM], $command->getSubscribedSignals());
        $this->assertFalse($command->handleSignal(\SIGTERM), 'returning false lets the loop exit on its own');
    }
}
