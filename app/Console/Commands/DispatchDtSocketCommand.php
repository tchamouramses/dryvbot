<?php

namespace App\Console\Commands;

use App\Services\DtOutboundQueueService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DispatchDtSocketCommand extends Command
{
    protected $signature = 'dt:dispatch-remote-socket';

    protected $description = 'Dispatch queued delivery room commands to remote DT socket';

    public function handle(DtOutboundQueueService $outboundQueue): int
    {
        $address = (string) config('dt.remote_socket.address', '');

        if ($address === '') {
            $this->error('DT_REMOTE_SOCKET_ADDRESS is not configured.');

            return self::FAILURE;
        }

        $connectTimeout = (float) config('dt.remote_socket.connect_timeout', 5);
        $readTimeout = (int) config('dt.remote_socket.read_timeout', 60);
        $reconnectDelayMs = (int) config('dt.remote_socket.reconnect_delay_ms', 1000);
        $idlePollDelayMs = (int) config('dt.remote_socket.idle_poll_delay_ms', 300);

        $this->info("Connecting to remote DT dispatch socket at {$address}...");

        while (true) {
            Log::info('Attempting remote DT socket connection', [
                'address' => $address,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            [$socket, $transport] = $this->connectToRemoteSocket($address, $connectTimeout, $readTimeout);

            if (! is_resource($socket)) {
                Log::warning('Unable to connect to remote DT socket', [
                    'address' => $address,
                    'process' => 'dt:dispatch-remote-socket',
                ]);

                usleep($reconnectDelayMs * 1000);

                continue;
            }

            stream_set_timeout($socket, $readTimeout);
            $this->info('Remote DT socket connected. Dispatching delivery commands...');
            Log::info('Remote DT socket connected', [
                'address' => $address,
                'transport' => $transport,
                'read_timeout_seconds' => $readTimeout,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            while (! feof($socket)) {
                $nextMessage = $outboundQueue->pop();

                if ($nextMessage === null) {
                    usleep($idlePollDelayMs * 1000);
                    continue;
                }

                $encodedMessage = json_encode($nextMessage, JSON_UNESCAPED_SLASHES);

                if ($encodedMessage === false) {
                    Log::warning('Unable to encode outgoing remote DT message', [
                        'message' => $nextMessage,
                        'process' => 'dt:dispatch-remote-socket',
                    ]);

                    continue;
                }

                $result = $transport === 'websocket'
                    ? @fwrite($socket, $this->encodeWebSocketFrame($encodedMessage))
                    : @fwrite($socket, $encodedMessage . PHP_EOL);

                if ($result === false) {
                    // Push the message back if sending failed, then reconnect.
                    Log::warning('Remote DT command send failed, message returned to queue', [
                        'payload' => $nextMessage,
                        'transport' => $transport,
                        'process' => 'dt:dispatch-remote-socket',
                    ]);
                    $outboundQueue->push($nextMessage);
                    break;
                }

                Log::info('Remote DT command dispatched', [
                    'payload' => $nextMessage,
                    'process' => 'dt:dispatch-remote-socket',
                ]);
            }

            fclose($socket);
            Log::warning('Remote DT socket disconnected. Reconnecting...', ['process' => 'dt:dispatch-remote-socket']);
            usleep($reconnectDelayMs * 1000);
        }
    }

    /**
     * @return array{0: resource|null, 1: 'tcp'|'websocket'}
     */
    private function connectToRemoteSocket(string $address, float $connectTimeout, int $readTimeout): array
    {
        if (str_starts_with($address, 'ws://') || str_starts_with($address, 'wss://')) {
            return $this->connectToWebSocket($address, $connectTimeout, $readTimeout);
        }

        $errorNumber = 0;
        $errorMessage = '';
        $socket = @stream_socket_client($address, $errorNumber, $errorMessage, $connectTimeout);

        if (! is_resource($socket)) {
            Log::warning('Unable to connect to remote DT TCP socket', [
                'address' => $address,
                'error_number' => $errorNumber,
                'error_message' => $errorMessage,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            return [null, 'tcp'];
        }

        stream_set_timeout($socket, $readTimeout);

        Log::info('Remote DT TCP transport connected', [
            'address' => $address,
            'process' => 'dt:dispatch-remote-socket',
        ]);

        return [$socket, 'tcp'];
    }

    /**
     * @return array{0: resource|null, 1: 'websocket'}
     */
    private function connectToWebSocket(string $address, float $connectTimeout, int $readTimeout): array
    {
        $parts = parse_url($address);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            Log::warning('Invalid remote WebSocket address', [
                'address' => $address,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            return [null, 'websocket'];
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = (string) $parts['host'];
        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'wss' ? 443 : 80);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $transport = $scheme === 'wss' ? 'ssl' : 'tcp';
        $endpoint = sprintf('%s://%s:%d', $transport, $host, $port);

        $errorNumber = 0;
        $errorMessage = '';
        $socket = @stream_socket_client($endpoint, $errorNumber, $errorMessage, $connectTimeout);

        if (! is_resource($socket)) {
            Log::warning('Unable to connect to remote WebSocket endpoint', [
                'address' => $address,
                'endpoint' => $endpoint,
                'error_number' => $errorNumber,
                'error_message' => $errorMessage,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            return [null, 'websocket'];
        }

        stream_set_timeout($socket, $readTimeout);

        $webSocketKey = base64_encode(random_bytes(16));
        $hostHeader = ($scheme === 'ws' && $port === 80) || ($scheme === 'wss' && $port === 443)
            ? $host
            : sprintf('%s:%d', $host, $port);
        $headers = [
            sprintf('GET %s HTTP/1.1', $path),
            sprintf('Host: %s', $hostHeader),
            'Upgrade: websocket',
            'Connection: Upgrade',
            sprintf('Sec-WebSocket-Key: %s', $webSocketKey),
            'Sec-WebSocket-Version: 13',
            'User-Agent: DRYV-BOT-DT-Dispatcher/1.0',
            "\r\n",
        ];

        $result = @fwrite($socket, implode("\r\n", $headers));

        if ($result === false) {
            fclose($socket);
            Log::warning('Unable to send WebSocket handshake request', [
                'address' => $address,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            return [null, 'websocket'];
        }

        $responseHeaders = '';

        while (! str_contains($responseHeaders, "\r\n\r\n")) {
            $line = fgets($socket);

            if ($line === false) {
                fclose($socket);
                Log::warning('Remote WebSocket handshake response was empty', [
                    'address' => $address,
                    'process' => 'dt:dispatch-remote-socket',
                ]);

                return [null, 'websocket'];
            }

            $responseHeaders .= $line;
        }

        $expectedAccept = base64_encode(sha1($webSocketKey . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        $isStatusSwitchingProtocol = preg_match('/^HTTP\/1\.[01] 101 /i', $responseHeaders) === 1;
        $hasUpgradeHeader = preg_match('/\r\nUpgrade:\s*websocket\r\n/i', $responseHeaders) === 1;
        $hasConnectionUpgrade = preg_match('/\r\nConnection:\s*Upgrade\r\n/i', $responseHeaders) === 1;
        $hasExpectedAccept = preg_match('/\r\nSec-WebSocket-Accept:\s*' . preg_quote($expectedAccept, '/') . '\r\n/i', $responseHeaders) === 1;

        if (! $isStatusSwitchingProtocol || ! $hasUpgradeHeader || ! $hasConnectionUpgrade || ! $hasExpectedAccept) {
            fclose($socket);
            Log::warning('Remote WebSocket handshake failed', [
                'address' => $address,
                'response_headers' => $responseHeaders,
                'process' => 'dt:dispatch-remote-socket',
            ]);

            return [null, 'websocket'];
        }

        Log::info('Remote WebSocket handshake succeeded', [
            'address' => $address,
            'endpoint' => $endpoint,
            'path' => $path,
            'process' => 'dt:dispatch-remote-socket',
        ]);

        return [$socket, 'websocket'];
    }

    private function encodeWebSocketFrame(string $payload): string
    {
        $payloadLength = strlen($payload);
        $firstByte = 0x80 | 0x01;
        $maskingKey = random_bytes(4);
        $secondByte = 0x80;
        $extendedPayloadLength = '';

        if ($payloadLength <= 125) {
            $secondByte |= $payloadLength;
        } elseif ($payloadLength <= 65535) {
            $secondByte |= 126;
            $extendedPayloadLength = pack('n', $payloadLength);
        } else {
            $secondByte |= 127;
            $extendedPayloadLength = pack('N2', 0, $payloadLength);
        }

        $maskedPayload = '';

        for ($index = 0; $index < $payloadLength; $index++) {
            $maskedPayload .= $payload[$index] ^ $maskingKey[$index % 4];
        }

        return chr($firstByte) . chr($secondByte) . $extendedPayloadLength . $maskingKey . $maskedPayload;
    }
}
