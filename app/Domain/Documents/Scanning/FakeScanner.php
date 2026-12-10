<?php

namespace App\Domain\Documents\Scanning;

/**
 * Local development and tests only (never in production): reports the harmless EICAR test
 * string as malware and everything else as clean, so the whole flow can be tried without ClamAV.
 */
final class FakeScanner implements MalwareScanner
{
    public const EICAR = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    public function scan($stream): ScanResult
    {
        $content = stream_get_contents($stream);

        if ($content === false) {
            throw new ScannerUnavailable('Could not read the document.');
        }

        return str_contains($content, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE')
            ? ScanResult::infected('Eicar-Test-Signature')
            : ScanResult::clean();
    }

    public function ping(): bool
    {
        return true;
    }
}
