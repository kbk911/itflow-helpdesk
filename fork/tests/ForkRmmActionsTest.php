<?php

use PHPUnit\Framework\TestCase;

final class ForkRmmActionsTest extends TestCase
{
    private function scripts(): array
    {
        return [
            ['id' => 3, 'name' => 'Restart spooler', 'description' => 'Print fix', 'category' => 'Help desk', 'args' => [], 'default_timeout' => 60, 'hidden' => false, 'supported_platforms' => []],
            ['id' => 1, 'name' => 'Clear temp', 'description' => '', 'category' => 'help DESK', 'args' => ['-All'], 'default_timeout' => 5, 'hidden' => false, 'supported_platforms' => ['windows']],
            ['id' => 2, 'name' => 'Hidden one', 'description' => '', 'category' => 'Help desk', 'args' => [], 'default_timeout' => 60, 'hidden' => true, 'supported_platforms' => []],
            ['id' => 4, 'name' => 'Linux only', 'description' => '', 'category' => 'Help desk', 'args' => [], 'default_timeout' => 60, 'hidden' => false, 'supported_platforms' => ['linux']],
            ['id' => 5, 'name' => 'Other category', 'description' => '', 'category' => 'Maintenance', 'args' => [], 'default_timeout' => 300, 'hidden' => false, 'supported_platforms' => []],
            ['id' => 6, 'name' => 'Slow one', 'description' => null, 'category' => 'Help desk', 'args' => null, 'default_timeout' => 300, 'hidden' => false, 'supported_platforms' => null],
        ];
    }

    public function testActionsForWindowsAndLinux(): void
    {
        $this->assertSame(['script', 'reboot', 'patch_scan', 'patch_install'], array_keys(forkRmmActionsFor('windows')));
        $this->assertSame('Run a script', forkRmmActions()['script']);
    }

    public function testPatchActionsWindowsOnly(): void
    {
        $this->assertSame(['script', 'reboot'], array_keys(forkRmmActionsFor('linux')));
        $this->assertSame(['script', 'reboot'], array_keys(forkRmmActionsFor('darwin')));
        $this->assertSame(['script', 'reboot'], array_keys(forkRmmActionsFor('')));
    }

    public function testScriptsFilteredByCategoryHiddenPlatform(): void
    {
        $allowed = forkRmmScriptsAllowed($this->scripts(), 'Help desk', 'windows');

        $this->assertSame(['Clear temp', 'Restart spooler', 'Slow one'], array_column($allowed, 'name'));
        $this->assertSame(['id' => 1, 'name' => 'Clear temp', 'description' => '', 'args' => ['-All'], 'timeout' => 10], $allowed[0]);
        $this->assertSame('', $allowed[2]['description']);
        $this->assertSame([], $allowed[2]['args']);

        $linux = forkRmmScriptsAllowed($this->scripts(), 'Help desk', 'linux');
        $this->assertSame(['Linux only', 'Restart spooler', 'Slow one'], array_column($linux, 'name'));
    }

    public function testScriptTimeoutClamped(): void
    {
        $allowed = forkRmmScriptsAllowed($this->scripts(), 'help desk', 'windows');
        $this->assertSame([10, 60, 120], array_column($allowed, 'timeout'));
    }

    public function testDefaultCategory(): void
    {
        $this->assertSame('Help desk', forkRmmScriptCategory());
    }

    public function testRequestForEachAction(): void
    {
        $this->assertSame(
            ['method' => 'POST', 'path' => '/agents/abc%2F1/runscript/', 'body' => ['script' => 7, 'output' => 'wait', 'args' => ['-a', 'b c'], 'run_as_user' => false, 'env_vars' => [], 'timeout' => 60], 'timeout' => 75],
            forkRmmActionRequest('script', 'abc/1', ['script_id' => 7, 'args' => ['-a', 'b c'], 'timeout' => 60])
        );
        $this->assertSame(['method' => 'POST', 'path' => '/agents/A1/reboot/', 'body' => null, 'timeout' => 30], forkRmmActionRequest('reboot', 'A1'));
        $this->assertSame(['method' => 'POST', 'path' => '/winupdate/A1/scan/', 'body' => null, 'timeout' => 30], forkRmmActionRequest('patch_scan', 'A1'));
        $this->assertSame(['method' => 'POST', 'path' => '/winupdate/A1/install/', 'body' => null, 'timeout' => 30], forkRmmActionRequest('patch_install', 'A1'));
    }

    public function testUnknownActionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        forkRmmActionRequest('cmd', 'A1');
    }

    public function testScriptNotAllowedIsRefused(): void
    {
        $allowed = forkRmmScriptsAllowed($this->scripts(), 'Help desk', 'windows');

        $this->assertNull(forkRmmFindScript($allowed, 99));
        $this->assertNull(forkRmmFindScript($allowed, 2));   // hidden
        $this->assertNull(forkRmmFindScript($allowed, 5));   // other category
        $this->assertSame('Restart spooler', forkRmmFindScript($allowed, 3)['name']);
    }

    public function testCanAct(): void
    {
        $this->assertFalse(forkRmmCanAct(0));
        $this->assertFalse(forkRmmCanAct(1));
        $this->assertTrue(forkRmmCanAct(2));
        $this->assertTrue(forkRmmCanAct(3));
    }

    public function testNoteForSuccess(): void
    {
        $this->assertSame(
            "Kevin ran \"Run a script: Clear temp\" on PC-01 through Tactical RMM.\n\nOutput:\nDone",
            forkRmmNoteText('Kevin', 'Run a script: Clear temp', 'PC-01', true, "Done\n", '')
        );
        $this->assertSame(
            "Kevin ran \"Reboot now\" on PC-01 through Tactical RMM.",
            forkRmmNoteText('Kevin', 'Reboot now', 'PC-01', true, '', '')
        );
    }

    public function testNoteForFailure(): void
    {
        $this->assertSame(
            "Kevin tried \"Reboot now\" on PC-01 through Tactical RMM, but it failed: Unable to contact the agent",
            forkRmmNoteText('Kevin', 'Reboot now', 'PC-01', false, '', 'Unable to contact the agent')
        );
    }

    public function testNoteOutputCutAndPlain(): void
    {
        $note = forkRmmNoteText('Kevin', 'Run a script: X', 'PC-01', true, '<b>' . str_repeat('a', 25000), '');

        $this->assertStringContainsString("Output:\n<b>", $note);
        $this->assertStringEndsWith("\n(output cut)", $note);
        $output = substr($note, strpos($note, "Output:\n") + 8, -strlen("\n(output cut)"));
        $this->assertSame(20000, strlen($output));
    }

    public function testAnswerPlainStringIsOutput(): void
    {
        $this->assertSame(['ok' => true, 'output' => 'ok', 'error' => ''], forkRmmAnswer(200, '"ok"', ''));
        $this->assertSame(['ok' => true, 'output' => "line 1\nline 2", 'error' => ''], forkRmmAnswer(200, '"line 1\\nline 2"', ''));
    }

    public function testAnswerJsonObjectIsPrettyOutput(): void
    {
        $answer = forkRmmAnswer(200, '{"stdout":"hi","retcode":0}', '');
        $this->assertTrue($answer['ok']);
        $this->assertStringContainsString('"stdout": "hi"', $answer['output']);
    }

    public function testAnswerTacticalError(): void
    {
        $this->assertSame(['ok' => false, 'output' => '', 'error' => 'Unable to contact the agent'], forkRmmAnswer(400, '"Unable to contact the agent"', ''));
        $this->assertSame('Tactical RMM answered HTTP 500', forkRmmAnswer(500, '<html>oops</html>', '')['error']);
    }

    public function testAnswerKeyRefused(): void
    {
        $this->assertStringContainsString('turned the API key away (HTTP 401)', forkRmmAnswer(401, '{"detail":"Invalid"}', '')['error']);
        $this->assertStringContainsString('(HTTP 403)', forkRmmAnswer(403, '', '')['error']);
    }

    public function testAnswerUnreachable(): void
    {
        $this->assertSame(['ok' => false, 'output' => '', 'error' => "Couldn't reach Tactical RMM - Connection refused"], forkRmmAnswer(0, '', 'Connection refused'));
    }
}
