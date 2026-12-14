<?php

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ForkInfoTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testEmptyWhenUndefined(): void
    {
        require_once __DIR__ . '/../functions/fork_info.php';
        $this->assertSame('', forkSourceUrl());
        $this->assertSame('', forkSourceLinkHtml());
    }

    #[RunInSeparateProcess]
    public function testEmptyWhenNotHttp(): void
    {
        define('FORK_SOURCE_URL', 'javascript:alert(1)');
        require_once __DIR__ . '/../functions/fork_info.php';
        $this->assertSame('', forkSourceUrl());
        $this->assertSame('', forkSourceLinkHtml());
    }

    #[RunInSeparateProcess]
    public function testLinkEscaped(): void
    {
        define('FORK_SOURCE_URL', 'https://example.com/src?a="b"&c=<d>');
        require_once __DIR__ . '/../functions/fork_info.php';
        $this->assertSame('https://example.com/src?a="b"&c=<d>', forkSourceUrl());
        $this->assertSame(
            '<a href="https://example.com/src?a=&quot;b&quot;&amp;c=&lt;d&gt;" target="_blank" rel="noopener noreferrer">Source</a>',
            forkSourceLinkHtml()
        );
    }
}
