<?php

namespace App\Domain\Documents\Scanning;

/**
 * Talks to a ClamAV daemon (clamd) over TCP with the INSTREAM command, so the file never has to
 * be on the scanner's disk. Runs in our own infrastructure: documents never leave it (ADR 0017).
 *
 * Protocol: "zINSTREAM\0", then chunks of <4-byte big-endian length><data>, then a zero length.
 * clamd answers "stream: OK", "stream: <signature> FOUND" or "... ERROR".
 */
final class ClamdScanner implements MalwareScanner
{
    private const CHUNK_BYTES = 1024 * 1024;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly int $timeoutSeconds,
    ) {}

    public function scan($stream): ScanResult
    {
        $socket = $this->connect();

        try {
            $this->write($socket, "zINSTREAM\0");

            while (! feof($stream)) {
                $chunk = fread($stream, self::CHUNK_BYTES);

                if ($chunk === false) {
                    throw new ScannerUnavailable('Could not read the document.');
                }

                if ($chunk === '') {
                    continue;
                }

                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }

            $this->write($socket, pack('N', 0));
            $reply = $this->read($socket);
        } finally {
            fclose($socket);
        }

        if (preg_match('/^stream: OK$/', $reply) === 1) {
            return ScanResult::clean();
        }

        if (preg_match('/^stream: (.+) FOUND$/', $reply, $matches) === 1) {
            return ScanResult::infected($matches[1]);
        }

        // "INSTREAM size limit exceeded. ERROR" and every other answer: no verdict.
        throw new ScannerUnavailable('clamd gave no verdict.');
    }

    public function ping(): bool
    {
        try {
            $socket = $this->connect();
        } catch (ScannerUnavailable) {
            return false;
        }

        try {
            $this->write($socket, "zPING\0");

            return $this->read($socket) === 'PONG';
        } catch (ScannerUnavailable) {
            return false;
        } finally {
            fclose($socket);
        }
    }

    /** @return resource */
    private function connect()
    {
        $socket = @stream_socket_client(
            sprintf('tcp://%s:%d', $this->host, $this->port),
            $errorCode,
            $errorMessage,
            $this->timeoutSeconds,
        );

        if ($socket === false) {
            throw new ScannerUnavailable('clamd is not reachable.');
        }

        stream_set_timeout($socket, $this->timeoutSeconds);

        return $socket;
    }

    /** @param  resource  $socket */
    private function write($socket, string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $bytes = fwrite($socket, substr($data, $written));

            if ($bytes === false || $bytes === 0) {
                throw new ScannerUnavailable('Writing to clamd failed.');
            }

            $written += $bytes;
        }
    }

    /** @param  resource  $socket */
    private function read($socket): string
    {
        $reply = '';

        while (! feof($socket)) {
            $data = fread($socket, 8192);

            if ($data === false) {
                break;
            }

            if (stream_get_meta_data($socket)['timed_out']) {
                throw new ScannerUnavailable('clamd did not answer in time.');
            }

            $reply .= $data;

            if (str_contains($reply, "\0")) {
                break;
            }
        }

        return trim(str_replace("\0", '', $reply));
    }
}
