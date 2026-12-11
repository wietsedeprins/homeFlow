<?php

/*
 * Minimal stand-in for clamd's INSTREAM protocol, for ClamdScanner tests only.
 * Usage: php fake-clamd.php <port-file>. Listens on a random local port, writes the port to the
 * given file, answers one connection and exits. "EICAR" in the stream => FOUND, "TOOBIG" => ERROR.
 */

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false) {
    exit(1);
}
file_put_contents($argv[1], (string) parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT));

$client = stream_socket_accept($server, 10);
if ($client === false) {
    exit(1);
}

$command = '';
while (! str_ends_with($command, "\0")) {
    $command .= fread($client, 1);
}

if ($command === "zPING\0") {
    fwrite($client, "PONG\0");
    exit(0);
}

$content = '';
while (true) {
    $header = '';
    while (strlen($header) < 4) {
        $header .= fread($client, 4 - strlen($header));
    }
    $length = unpack('N', $header)[1];
    if ($length === 0) {
        break;
    }
    $chunk = '';
    while (strlen($chunk) < $length) {
        $chunk .= fread($client, $length - strlen($chunk));
    }
    $content .= $chunk;
}

$reply = match (true) {
    str_contains($content, 'TOOBIG') => "INSTREAM size limit exceeded. ERROR\0",
    str_contains($content, 'EICAR') => "stream: Eicar-Test-Signature FOUND\0",
    default => "stream: OK\0",
};
fwrite($client, $reply);
fclose($client);
