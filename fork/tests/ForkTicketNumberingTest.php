<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ForkTicketNumberingTest extends TestCase
{
    public function testPrefixForEachToken(): void
    {
        $december = new DateTimeImmutable('2026-12-23');
        $this->assertSame('2026-12-', forkTicketPrefixFor('{YYYY}-{MM}-', $december));
        $this->assertSame('TCK-2612-', forkTicketPrefixFor('TCK-{YY}{MM}-', $december));
        $this->assertSame('2027-01-', forkTicketPrefixFor('{YYYY}-{MM}-', new DateTimeImmutable('2027-01-01')));
    }

    public function testMonthTurnsAtMidnightInItflowsTimezone(): void
    {
        $utc = new DateTimeImmutable('2026-12-31 22:30:00', new DateTimeZone('UTC'));
        $this->assertSame('2026-12-', forkTicketPrefixFor('{YYYY}-{MM}-', $utc));
        $this->assertSame('2027-01-', forkTicketPrefixFor('{YYYY}-{MM}-', $utc->setTimezone(new DateTimeZone('Africa/Johannesburg'))));
        $this->assertSame('Africa/Johannesburg', forkTicketNow('Africa/Johannesburg')->getTimezone()->getName());
    }

    public function testUnknownTimezoneStillGivesATime(): void
    {
        $this->assertEqualsWithDelta(time(), forkTicketNow('Not/AZone')->getTimestamp(), 5);
    }

    #[DataProvider('formats')]
    public function testFormatProblem(string $format, bool $fine): void
    {
        $this->assertSame($fine, forkTicketFormatProblem($format) === '', $format);
    }

    public static function formats(): array
    {
        return [
            ['{YYYY}-{MM}-', true],
            ['TCK-{YY}{MM}-', true],
            ['{MM}{YYYY}T', true],
            ['{YYYY}-', false],
            ['', false],
            ['{YYYY}-{MM}', false],
            ['{YYYY}/{MM}/', false],
            ['{YYYY}-{MM}-{DD}-', false],
            ['[{YYYY}-{MM}-', false],
            ["{YYYY}-{MM}-\n", false],
            [str_repeat('A', 30) . '{MM}-', false],
        ];
    }

    public function testNothingWithoutADatabase(): void
    {
        $this->assertNull(forkTicketNumbering());
        forkTicketPrefixRefresh();
        $this->assertSame(['TCK-', []], forkTicketPrefixCheck('TCK-', ['fork_ticket_monthly' => '1', 'fork_ticket_format' => '{MM}-']));
        $this->assertSame('', forkTicketNumberingFieldsHtml());
    }
}
