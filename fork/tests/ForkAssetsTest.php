<?php

use PHPUnit\Framework\TestCase;

final class ForkAssetsTest extends TestCase
{
    private function last(array $more = []): array
    {
        return $more + ['signin_user' => 'ACME\\jane', 'signin_started_at' => '2026-12-23 08:00:00', 'signin_seen_at' => '2026-12-23 09:00:00'];
    }

    public function testNobodyIsRecordedWhenNobodyIsSignedIn(): void
    {
        $device = ['status' => 'online', 'logged_user' => 'jane', 'signed_in' => true];
        $this->assertSame('jane', forkSigninUser($device));
        // Tactical names the last user when nobody is signed in now
        $this->assertSame('', forkSigninUser(['signed_in' => false] + $device));
        $this->assertSame('', forkSigninUser(['status' => 'offline'] + $device));
        $this->assertSame('', forkSigninUser(['logged_user' => ' '] + $device));
    }

    public function testAnRmmThatDoesNotSayIsNotRecorded(): void
    {
        $this->assertSame('', forkSigninUser(['status' => 'online', 'logged_user' => 'jane']));
    }

    public function testSameUserAtTheNextSyncCarriesOn(): void
    {
        $this->assertTrue(forkSigninContinues($this->last(), 'acme\\JANE', '2026-12-23 09:15:00', null));
        $this->assertTrue(forkSigninContinues($this->last(), 'ACME\\jane', '2026-12-23 09:15:00', '2026-12-23 07:55:00'));
    }

    public function testAnotherUserAGapOrARestartStartsAnew(): void
    {
        $this->assertFalse(forkSigninContinues(null, 'jane', '2026-12-23 09:15:00', null));
        $this->assertFalse(forkSigninContinues($this->last(), 'ACME\\pete', '2026-12-23 09:15:00', null));
        $this->assertFalse(forkSigninContinues($this->last(), 'ACME\\jane', '2026-12-23 09:46:00', null));
        $this->assertFalse(forkSigninContinues($this->last(), 'ACME\\jane', '2026-12-23 09:15:00', '2026-12-23 09:05:00'));
    }

    public function testSecondsAreOnlyThoseInThePeriod(): void
    {
        $this->assertSame(3600, forkSigninSeconds($this->last(), '2026-12-23', '2026-12-23'));
        $night = $this->last(['signin_started_at' => '2026-12-22 22:00:00', 'signin_seen_at' => '2026-12-23 02:00:00']);
        $this->assertSame(7200, forkSigninSeconds($night, '2026-12-23', '2026-12-23'));
        $this->assertSame(7200, forkSigninSeconds($night, '2026-12-01', '2026-12-22'));
        $this->assertSame(0, forkSigninSeconds($night, '2026-12-24', '2026-12-31'));
    }

    public function testRemoteKinds(): void
    {
        $this->assertSame(['control' => 'Remote session', 'background' => 'Remote background'], forkRemoteKinds());
    }

    public function testRemoteUrlsGoThroughTheLog(): void
    {
        $_SESSION['csrf_token'] = 'tok';
        $urls = forkRemoteUrls(['rmm_device_id' => 7], ['open' => 'https://rmm/a', 'control' => 'https://rmm/c'], 3);
        $this->assertSame('https://rmm/a', $urls['open']);
        $this->assertSame('/agent/post.php?fork_remote=control&device_id=7&ticket_id=3&csrf_token=tok', $urls['control']);
        $this->assertArrayNotHasKey('background', $urls);
        $this->assertSame([], forkRemoteUrls(null, []));
    }

    public function testGroupings(): void
    {
        $this->assertSame('company', forkAssetGrouping('company'));
        $this->assertSame('tactical', forkAssetGrouping('tactical'));
        $this->assertSame('', forkAssetGrouping('1; DROP'));
        $row = ['client_id' => 4, 'client_name' => 'Acme', 'rmm_device_id' => 9, 'rmm_client_id' => 2, 'rmm_client_name' => 'Acme Ltd', 'rmm_device_site' => 'Head Office'];
        $this->assertSame(['4', 'Acme'], forkAssetGroupOf($row, 'company'));
        $this->assertSame(['2|Head Office', 'Acme Ltd / Head Office'], forkAssetGroupOf($row, 'tactical'));
        $this->assertSame(['', 'Not in Tactical RMM'], forkAssetGroupOf(['rmm_device_id' => null] + $row, 'tactical'));
        $this->assertSame(['0', 'No client'], forkAssetGroupOf(['client_id' => null, 'client_name' => null], 'company'));
    }
}
