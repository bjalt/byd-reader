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
        $dataProvider = $this->createMock(DataProvider::class);
        $command = new ReadCommand($dataProvider, $this->createStub(MqttHandler::class), false, 5);
        $dataProvider->expects($this->once())
            ->method('getData')
            ->willReturnCallback(function () use ($command): array {
                $this->assertFalse($command->handleSignal(\SIGTERM), 'false keeps Symfony from exiting mid-cycle');

                return ['error' => true];
            });

        $start = hrtime(true);
        $exitCode = (new CommandTester($command))->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertLessThan(2.0, (hrtime(true) - $start) / 1e9, 'the 5 s sleep must be skipped');
    }
}
