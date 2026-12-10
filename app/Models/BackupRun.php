<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * One backup or restore check (ADR 0015). File names and counts only.
 *
 * @property string $id
 * @property string $type
 * @property string $status
 * @property string|null $file
 * @property int|null $size_bytes
 * @property array<string, mixed>|null $details
 * @property string|null $error
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class BackupRun extends Model
{
    use HasUuids;

    public const BACKUP = 'backup';

    public const RESTORE_CHECK = 'restore_check';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'details' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public static function start(string $type): self
    {
        $run = new self;
        $run->forceFill(['type' => $type, 'status' => 'running', 'started_at' => now()])->save();

        return $run;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function succeed(?string $file, ?int $sizeBytes, array $details = []): void
    {
        $this->forceFill([
            'status' => 'succeeded',
            'file' => $file,
            'size_bytes' => $sizeBytes,
            'details' => $details === [] ? null : $details,
            'finished_at' => now(),
        ])->save();
    }

    public function fail(Throwable $exception): void
    {
        $this->forceFill([
            'status' => 'failed',
            // The exception class and the start of its message: enough to diagnose, never data.
            'error' => Str::limit($exception::class.': '.$exception->getMessage(), 490),
            'finished_at' => now(),
        ])->save();
    }

    public static function lastSucceeded(string $type): ?self
    {
        return self::query()
            ->where('type', $type)
            ->where('status', 'succeeded')
            ->latest('finished_at')
            ->first();
    }
}
