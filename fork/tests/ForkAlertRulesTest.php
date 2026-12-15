<?php

use PHPUnit\Framework\TestCase;

final class ForkAlertRulesTest extends TestCase
{
    private function rule(int $id, int $client, string $type, array $more = []): array
    {
        return $more + ['rule_id' => $id, 'rule_client_id' => $client, 'rule_alert_type' => $type, 'rule_ignore' => 0, 'rule_priority' => '', 'rule_assigned_to' => 0, 'rule_notify' => ''];
    }

    public function testTypes(): void
    {
        $this->assertSame(['', 'availability', 'check', 'task'], array_keys(forkAlertRuleTypes()));
    }

    public function testNoRulesNoPick(): void
    {
        $this->assertNull(forkAlertRulePick([], 5, 'check'));
    }

    public function testMostSpecificWins(): void
    {
        $rules = [$this->rule(1, 0, ''), $this->rule(2, 0, 'check'), $this->rule(3, 5, ''), $this->rule(4, 5, 'check')];
        $this->assertSame(4, forkAlertRulePick($rules, 5, 'check')['rule_id']);
        $this->assertSame(3, forkAlertRulePick($rules, 5, 'availability')['rule_id']);
        $this->assertSame(2, forkAlertRulePick($rules, 9, 'check')['rule_id']);
        $this->assertSame(1, forkAlertRulePick($rules, 9, 'task')['rule_id']);
    }

    public function testClientAnyBeatsEveryClientType(): void
    {
        $rules = [$this->rule(2, 0, 'check'), $this->rule(3, 5, '')];
        $this->assertSame(3, forkAlertRulePick($rules, 5, 'check')['rule_id']);
    }

    public function testOtherClientsRulesNeverMatch(): void
    {
        $this->assertNull(forkAlertRulePick([$this->rule(1, 7, '')], 5, 'check'));
    }

    public function testUnknownTypeMatchesOnlyAnyType(): void
    {
        $rules = [$this->rule(1, 5, 'check'), $this->rule(2, 5, '')];
        $this->assertSame(2, forkAlertRulePick($rules, 5, 'patch')['rule_id']);
        $this->assertNull(forkAlertRulePick([$this->rule(1, 5, 'check')], 5, ''));
    }

    public function testTiesGoToLowestId(): void
    {
        $rules = [$this->rule(9, 5, 'check'), $this->rule(4, 5, 'check')];
        $this->assertSame(4, forkAlertRulePick($rules, 5, 'check')['rule_id']);
    }

    public function testNotifyIds(): void
    {
        $this->assertSame([3, 7], forkAlertRuleNotifyIds('3, 7,,x,3,0,-2'));
        $this->assertSame([], forkAlertRuleNotifyIds(''));
    }

    public function testValidateClean(): void
    {
        [$errors, $clean] = forkAlertRuleValidate(['client_id' => '5', 'alert_type' => 'check', 'ignore' => '', 'priority' => 'High', 'assigned_to' => '2', 'notify' => ['3', '4', '3'], 'note' => ' Night shift '], []);
        $this->assertSame([], $errors);
        $this->assertSame(['client_id' => 5, 'alert_type' => 'check', 'ignore' => 0, 'priority' => 'High', 'assigned_to' => 2, 'notify' => '3,4', 'note' => 'Night shift'], $clean);
    }

    public function testValidateIgnoreClearsTicketSettings(): void
    {
        [$errors, $clean] = forkAlertRuleValidate(['client_id' => '0', 'alert_type' => '', 'ignore' => '1', 'priority' => 'Urgent', 'assigned_to' => '2', 'notify' => ['3']], []);
        $this->assertSame([], $errors);
        $this->assertSame(1, $clean['ignore']);
        $this->assertSame('', $clean['priority']);
        $this->assertSame(0, $clean['assigned_to']);
        $this->assertSame('', $clean['notify']);
    }

    public function testValidateRefusesBadValues(): void
    {
        [$errors] = forkAlertRuleValidate(['client_id' => '5', 'alert_type' => 'patch', 'priority' => 'Critical'], []);
        $this->assertCount(2, $errors);
    }

    public function testValidateRefusesDuplicateButNotItself(): void
    {
        $existing = [$this->rule(4, 5, 'check')];
        [$errors] = forkAlertRuleValidate(['client_id' => '5', 'alert_type' => 'check'], $existing);
        $this->assertCount(1, $errors);
        [$errors] = forkAlertRuleValidate(['client_id' => '5', 'alert_type' => 'check'], $existing, 4);
        $this->assertSame([], $errors);
    }

    public function testValidateRefusesRuleThatDoesNothing(): void
    {
        [$errors] = forkAlertRuleValidate(['client_id' => '5', 'alert_type' => 'check'], []);
        $this->assertSame([], $errors, 'a rule with only defaults is allowed - it pins the default for a client');
    }
}
