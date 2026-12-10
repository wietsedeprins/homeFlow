<?php

namespace App\Domain\Maintenance;

use App\Domain\Maintenance\Notifications\MaintenanceReminderNotification;
use App\Domain\Properties\Enums\PropertyStatus;
use App\Models\MaintenanceTask;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;

/**
 * Daily reminders to owners (ADR 0011): once before the due date and once when overdue. Each task
 * is claimed with a conditional update before sending, so a retried or overlapping run never mails
 * twice for the same task.
 */
class MaintenanceReminders
{
    /** @return array{upcoming: int, overdue: int} Number of tasks reminded. */
    public function send(): array
    {
        $before = Config::integer('homeflow.maintenance.remind_days_before');
        $after = Config::integer('homeflow.maintenance.overdue_days_after');
        $today = today();

        return [
            'upcoming' => $this->remind(
                fn (Builder $q) => $q->whereBetween('due_on', [$today->toDateString(), $today->copy()->addDays($before)->toDateString()]),
                'reminder_sent_at',
                false,
            ),
            'overdue' => $this->remind(
                fn (Builder $q) => $q->where('due_on', '<=', $today->copy()->subDays($after)->toDateString()),
                'overdue_reminder_sent_at',
                true,
            ),
        ];
    }

    /**
     * @param  \Closure(Builder<MaintenanceTask>): mixed  $window
     */
    private function remind(\Closure $window, string $column, bool $overdue): int
    {
        $count = 0;

        $this->candidates()->whereNull($column)->where($window)->orderBy('id')->each(function (MaintenanceTask $task) use ($column, $overdue, &$count) {
            // Claim: only the run that flips the column sends.
            $claimed = MaintenanceTask::query()->whereKey($task->id)->planned()->whereNull($column)->update([$column => now()]);
            if ($claimed !== 1) {
                return;
            }

            $owners = User::query()
                ->whereIn('id', PropertyOwnership::query()->where('property_id', $task->property_id)->current()->select('user_id'))
                ->get()
                ->filter(fn (User $user) => $user->isActive());

            if ($owners->isNotEmpty()) {
                Notification::send($owners, new MaintenanceReminderNotification($task, $overdue));
                $count++;
            }
        });

        return $count;
    }

    /**
     * Planned tasks of active plans on active properties, whose installation (if any) is in use.
     *
     * @return Builder<MaintenanceTask>
     */
    private function candidates(): Builder
    {
        return MaintenanceTask::query()
            ->with(['plan', 'property'])
            ->planned()
            ->whereHas('plan', fn (Builder $plan) => $plan
                ->where('is_active', true)
                ->where(fn (Builder $q) => $q->whereNull('asset_id')->orWhereHas('asset', fn (Builder $a) => $a->whereNull('archived_at'))))
            ->whereHas('property', fn (Builder $property) => $property->where('status', PropertyStatus::Active));
    }
}
