<?php

namespace App\Command;

use App\Byd\DataProvider;
use App\Mqtt\MqttHandler;
use DateTime;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:read',
    description: 'Continuously read the BYD HVS via Modbus and publish it to MQTT',
)]
class ReadCommand extends Command implements LoggerAwareInterface, SignalableCommandInterface
{
    use LoggerAwareTrait;

    private bool $stopRequested = false;

    public function __construct(
        private DataProvider $dataProvider,
        private MqttHandler $mqttHandler,
        private bool $dataExport,
        private int $interval,
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Starting Logger');
        if ($this->dataExport === true) {
            $io->info('Logging to file enabled');
        } else {
            $io->info('Logging to file disabled');
        }

        $io->info('Writing autodiscovery');
        $this->mqttHandler->writeAutodiscovery();

        if (!is_int($this->interval) || $this->interval < 1) {
            $io->error('Interval must be an integer greater than 0');

            return Command::FAILURE;
        }

        while (!$this->stopRequested) {
            $this->readAndWriteToFile($io);
            if (!$this->stopRequested) {
                // A stop signal interrupts sleep(), so shutdown does not wait out the interval.
                sleep($this->interval);
            }
        }

        $io->info('Stopped');

        return Command::SUCCESS;
    }

    public function getSubscribedSignals(): array
    {
        // The SIG* constants only exist with the pcntl extension; without it there is nothing to subscribe to.
        return \defined('SIGTERM') ? [\SIGINT, \SIGTERM] : [];
    }

    /**
     * Finishes the current read and publish instead of exiting mid-cycle.
     */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stopRequested = true;

        return false;
    }

    public function readAndWriteToFile(SymfonyStyle $io): void
    {
        $data = $this->dataProvider->getData();

        $rows = [];
        foreach ($data as $name =>$value) {
            $rows[] = [$name, $value];
        }

        $io->horizontalTable(
            ['Name', 'Value'],
            $rows
        );

        if ($data['error']) {
            return;
        }

        $this->mqttHandler->updateState($data);

        if ($this->dataExport) {
            // open file with name 'data.csv' in append mode
            $file = fopen('data.csv', 'ab');
            $csvData = [(new DateTime())->format(DateTime::ATOM), ... $data];
            fputcsv($file, $csvData);
            fclose($file);
        }
    }
}
