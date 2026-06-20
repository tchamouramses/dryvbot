<?php

namespace App\Console\Commands;

use App\Services\DtStatusService;
use App\Services\DtOutboundQueueService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ConsumeDtSocketCommand extends Command
{
    protected $signature = 'dt:sync-local-socket';

    protected $description = 'Consume local DT status socket and synchronize application state';

    public function handle(DtStatusService $statusService, DtOutboundQueueService $outboundQueue): int
    {
        $address = (string) config('dt.local_socket.address', '');

        if ($address === '') {
            $this->error('DT_LOCAL_SOCKET_ADDRESS is not configured.');

            return self::FAILURE;
        }

        $connectTimeout = (float) config('dt.local_socket.connect_timeout', 5);
        $readTimeout = (int) config('dt.local_socket.read_timeout', 60);
        $reconnectDelayMs = (int) config('dt.local_socket.reconnect_delay_ms', 1000);

        $this->info("Connecting to local DT sync socket at {$address}...");

        while (true) {
            Log::info('Attempting local DT socket connection', [
                'address' => $address,
                'process' => 'dt:sync-local-socket',
            ]);

            $socket = @stream_socket_client($address, $errorNumber, $errorMessage, $connectTimeout);

            if (! is_resource($socket)) {
                Log::warning('Unable to connect to DT socket', [
                    'address' => $address,
                    'error_number' => $errorNumber,
                    'error_message' => $errorMessage,
                    'process' => 'dt:sync-local-socket',
                ]);

                usleep($reconnectDelayMs * 1000);

                continue;
            }

            stream_set_timeout($socket, $readTimeout);
            $this->info('Local DT socket connected. Listening for status events...');
            Log::info('Local DT socket connected', [
                'address' => $address,
                'read_timeout_seconds' => $readTimeout,
                'process' => 'dt:sync-local-socket',
            ]);

            while (! feof($socket)) {
                $rawLine = fgets($socket);

                if ($rawLine === false) {
                    $metadata = stream_get_meta_data($socket);

                    if (($metadata['timed_out'] ?? false) === true) {
                        continue;
                    }

                    break;
                }

                $line = trim($rawLine);
                if ($line === '') {
                    continue;
                }

                $payload = json_decode($line, true);

                if (! is_array($payload)) {
                    Log::warning('Invalid JSON received from DT socket', [
                        'payload' => $line,
                        'process' => 'dt:sync-local-socket',
                    ]);

                    continue;
                }

                Log::info('Local DT status message received', [
                    'type' => $payload['type'] ?? null,
                    'state' => $payload['state'] ?? null,
                    'target' => $payload['target'] ?? null,
                    'process' => 'dt:sync-local-socket',
                ]);

                $messagesToPublish = $statusService->handleStatusEvent($payload);

                if ($messagesToPublish !== []) {
                    Log::info('Local DT status generated outbound commands', [
                        'commands_count' => count($messagesToPublish),
                        'process' => 'dt:sync-local-socket',
                    ]);
                }

                foreach ($messagesToPublish as $outgoingMessage) {
                    $outboundQueue->push($outgoingMessage);
                }
            }

            fclose($socket);
            Log::warning('Local DT socket disconnected. Reconnecting...', ['process' => 'dt:sync-local-socket']);
            usleep($reconnectDelayMs * 1000);
        }
    }
}
