<?php

namespace Tests\Feature\Support;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Hosting (Nimbus Go) hanya menjalankan cron tiap 6 menit (`*\/6`). Jadwal di menit lain tidak
 * pernah jalan, jadi setiap tugas terjadwal wajib di menit kelipatan 6.
 */
class ScheduleCronStepTest extends TestCase
{
    public function test_every_scheduled_task_runs_on_a_minute_divisible_by_six(): void
    {
        $events = $this->app->make(Schedule::class)->events();
        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            $minute = explode(' ', $event->expression)[0];
            $this->assertMatchesRegularExpression('/^\d+$/', $minute, $event->description ?? $event->command);
            $this->assertSame(0, ((int) $minute) % 6, ($event->command ?? '').' dijadwalkan di menit '.$minute);
        }
    }
}
