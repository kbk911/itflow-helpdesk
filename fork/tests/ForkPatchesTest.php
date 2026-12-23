<?php

use PHPUnit\Framework\TestCase;

final class ForkPatchesTest extends TestCase
{
    public function testStates(): void
    {
        $this->assertSame('installed', forkPatchState(['installed' => true, 'action' => 'approve']));
        $this->assertSame('approved', forkPatchState(['installed' => false, 'action' => 'approve']));
        $this->assertSame('ignored', forkPatchState(['installed' => false, 'action' => 'ignore']));
        $this->assertSame('required', forkPatchState(['installed' => false, 'action' => 'nothing']));
        $this->assertSame('required', forkPatchState(['installed' => false, 'action' => 'inherit']));
    }

    public function testRowsAreTidiedAndWorstFirst(): void
    {
        $rows = forkPatchRows([
            ['id' => 1, 'kb' => 'KB1', 'title' => 'Low one', 'severity' => 'Low', 'installed' => false, 'action' => 'nothing', 'date_installed' => null],
            ['id' => 2, 'kb' => 'KB2', 'title' => 'Critical one', 'severity' => 'Critical', 'installed' => false, 'action' => 'nothing', 'date_installed' => null],
            ['id' => 3, 'kb' => null, 'title' => 'Done', 'severity' => '', 'installed' => true, 'action' => 'approve', 'date_installed' => '12 09 2026 03:14'],
            'junk',
        ]);
        $this->assertSame([2, 1, 3], array_column($rows, 'id'));
        $this->assertSame('Other', $rows[2]['severity']);
        $this->assertSame('2026-12-09 03:14:00', $rows[2]['installed_at']);
        $this->assertNull($rows[0]['installed_at']);
    }

    public function testOnlyThisPcsPatchesNotYetInstalledCanBeChanged(): void
    {
        $rows = forkPatchRows([['id' => 1, 'installed' => false], ['id' => 2, 'installed' => true]]);
        $this->assertSame([1], forkPatchPick($rows, ['1', '2', '99', 'x', '1']));
    }

    public function testSchedules(): void
    {
        $this->assertSame('Mon, Wed at 03:00', forkPatchSchedule(['run_time_frequency' => 'daily', 'run_time_days' => [2, 0], 'run_time_hour' => 3]));
        $this->assertSame('Every day at 22:00', forkPatchSchedule(['run_time_frequency' => 'daily', 'run_time_days' => [0, 1, 2, 3, 4, 5, 6], 'run_time_hour' => 22]));
        $this->assertSame('Monthly, on day 15 at 03:00', forkPatchSchedule(['run_time_frequency' => 'monthly', 'run_time_day' => 15, 'run_time_hour' => 3]));
        $this->assertSame('', forkPatchSchedule(['run_time_frequency' => 'daily', 'run_time_days' => [], 'run_time_hour' => 3]));
        $this->assertSame('', forkPatchSchedule(['run_time_frequency' => 'inherit', 'run_time_hour' => 3]));
        $this->assertSame('', forkPatchSchedule([]));
    }

    public function testPolicyApproval(): void
    {
        $policy = ['critical' => 'approve', 'low' => 'manual', 'other' => 'approve'];
        $this->assertTrue(forkPatchPolicyApproves($policy, 'Critical'));
        $this->assertFalse(forkPatchPolicyApproves($policy, 'Low'));
        $this->assertTrue(forkPatchPolicyApproves($policy, 'Other'));
        $this->assertFalse(forkPatchPolicyApproves([], 'Critical'));
    }
}
