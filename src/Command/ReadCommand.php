<?php

namespace App\Command;

use App\Byd\DataProvider;
use App\Mqtt\MqttHandler;
use DateTime;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:read',
    description: 'Continuously read the BYD HVS via Modbus and publish it to MQTT',
)]
class ReadCommand extends Command implements LoggerAwareInterface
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
            $this->readAndPublish($io);
            if (!$this->stopRequested) {
                // Skipped when the signal arrived during the read; a signal during sleep() cuts it short.
                sleep($this->interval);
            }
        }

        $io->info('Stopped');

        return Command::SUCCESS;
    }

    public function getSubscribedSignals(): array
    {
        // Same check as Console's Application: without pcntl, subscribing makes it throw.
        return \defined('SIGINT') && SignalRegistry::isSupported() ? [\SIGINT, \SIGTERM] : [];
    }

    /**
     * The first signal returns false so Symfony does not exit and the loop stops on its own; a second one forces the
     * exit, for a cycle stuck on a slow broker.
     */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if ($this->stopRequested) {
            return 128 + $signal;
        }
        $this->stopRequested = true;

        return false;
    }

    private function readAndPublish(SymfonyStyle $io): void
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
            // Relative to the CWD, which is /app in the container.
            $file = fopen('data.csv', 'ab');
            $csvData = [(new DateTime())->format(DateTime::ATOM), ... $data];
            // Explicit escape: PHP 8.4 deprecates relying on the default; '\\' keeps the existing format.
            fputcsv($file, $csvData, escape: '\\');
            fclose($file);
        }
    }
}
