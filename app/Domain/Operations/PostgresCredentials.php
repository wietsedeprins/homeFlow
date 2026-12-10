<?php

namespace App\Domain\Operations;

/**
 * Connection settings of the application database as libpq environment variables, so pg_dump and
 * pg_restore never get the password on their command line (visible in the process list).
 */
final class PostgresCredentials
{
    /**
     * @return array<string, string>
     */
    public static function environment(?string $database = null): array
    {
        $connection = config()->string('database.default');
        $prefix = "database.connections.{$connection}";

        // The port is a string from .env, or an integer when set in code.
        $port = config("{$prefix}.port");

        return [
            'PGHOST' => config()->string("{$prefix}.host"),
            'PGPORT' => is_int($port) || is_string($port) ? (string) $port : '5432',
            'PGUSER' => config()->string("{$prefix}.username"),
            'PGPASSWORD' => config()->string("{$prefix}.password", ''),
            'PGDATABASE' => $database ?? config()->string("{$prefix}.database"),
        ];
    }
}
