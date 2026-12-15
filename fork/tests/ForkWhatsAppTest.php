<?php

use PHPUnit\Framework\TestCase;

final class ForkWhatsAppTest extends TestCase
{
    private function payload(array $value): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'WABA', 'changes' => [['field' => 'messages', 'value' => $value]]]]];
    }

    public function testSignature(): void
    {
        $body = '{"a":1}';
        $good = 'sha256=' . hash_hmac('sha256', $body, 'secret');
        $this->assertTrue(forkWaSignatureOk($body, $good, 'secret'));
        $this->assertFalse(forkWaSignatureOk($body, $good, 'other'));
        $this->assertFalse(forkWaSignatureOk($body, '', 'secret'));
        $this->assertFalse(forkWaSignatureOk($body, $good, ''), 'no app secret set - nothing is trusted');
        $this->assertFalse(forkWaSignatureOk($body . ' ', $good, 'secret'));
    }

    public function testVerify(): void
    {
        $q = ['hub_mode' => 'subscribe', 'hub_verify_token' => 'tok', 'hub_challenge' => '12345'];
        $this->assertSame('12345', forkWaVerify($q, 'tok'));
        $this->assertNull(forkWaVerify($q, 'other'));
        $this->assertNull(forkWaVerify($q, ''));
        $this->assertNull(forkWaVerify(['hub_mode' => 'unsubscribe'] + $q, 'tok'));
    }

    public function testParseTextImageDocumentAndVoice(): void
    {
        $parsed = forkWaParse($this->payload([
            'contacts' => [['profile' => ['name' => 'Thandi'], 'wa_id' => '27821234567']],
            'messages' => [
                ['from' => '27821234567', 'id' => 'wamid.1', 'timestamp' => '1765800000', 'type' => 'text', 'text' => ['body' => 'Printer is down']],
                ['from' => '27821234567', 'id' => 'wamid.2', 'timestamp' => '1765800001', 'type' => 'image', 'image' => ['id' => 'MEDIA1', 'mime_type' => 'image/jpeg', 'caption' => 'See error']],
                ['from' => '27821234567', 'id' => 'wamid.3', 'timestamp' => '1765800002', 'type' => 'document', 'document' => ['id' => 'MEDIA2', 'mime_type' => 'application/pdf', 'filename' => 'quote.pdf']],
                ['from' => '27821234567', 'id' => 'wamid.4', 'timestamp' => '1765800003', 'type' => 'audio', 'audio' => ['id' => 'MEDIA3', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]],
                ['from' => '27821234567', 'id' => 'wamid.5', 'timestamp' => '1765800004', 'type' => 'sticker', 'sticker' => ['id' => 'S']],
            ],
        ]));
        $m = $parsed['messages'];
        $this->assertCount(5, $m);
        $this->assertSame(['wamid' => 'wamid.1', 'from' => '27821234567', 'name' => 'Thandi', 'kind' => 'text', 'body' => 'Printer is down', 'media_id' => '', 'media_type' => '', 'filename' => '', 'sent_at' => 1765800000], $m[0]);
        $this->assertSame(['image', 'See error', 'MEDIA1', 'image/jpeg'], [$m[1]['kind'], $m[1]['body'], $m[1]['media_id'], $m[1]['media_type']]);
        $this->assertSame(['document', 'quote.pdf'], [$m[2]['kind'], $m[2]['filename']]);
        $this->assertSame(['audio', 'audio/ogg'], [$m[3]['kind'], $m[3]['media_type']]);
        $this->assertSame(['sticker', ''], [$m[4]['kind'], $m[4]['media_id']], 'a kind we do not keep still comes through, with no media');
    }

    public function testParseStatuses(): void
    {
        $parsed = forkWaParse($this->payload(['statuses' => [
            ['id' => 'wamid.out1', 'status' => 'delivered', 'timestamp' => '1', 'recipient_id' => '27821234567'],
            ['id' => 'wamid.out2', 'status' => 'failed', 'timestamp' => '1', 'errors' => [['code' => 131047, 'title' => 'Re-engagement message']]],
        ]]));
        $this->assertSame([['wamid' => 'wamid.out1', 'status' => 'delivered', 'error' => ''], ['wamid' => 'wamid.out2', 'status' => 'failed', 'error' => '131047 Re-engagement message']], $parsed['statuses']);
        $this->assertSame([], $parsed['messages']);
    }

    public function testParseJunk(): void
    {
        $this->assertSame(['messages' => [], 'statuses' => []], forkWaParse([]));
        $this->assertSame(['messages' => [], 'statuses' => []], forkWaParse(['entry' => 'x']));
        $this->assertSame([], forkWaParse($this->payload(['messages' => [['type' => 'text']]]))['messages'], 'no id or sender - dropped');
    }

    public function testStatusOnlyMovesForward(): void
    {
        $this->assertSame('delivered', forkWaNextStatus('sent', 'delivered'));
        $this->assertSame('read', forkWaNextStatus('delivered', 'read'));
        $this->assertSame('read', forkWaNextStatus('read', 'delivered'), 'a late delivered does not undo read');
        $this->assertSame('failed', forkWaNextStatus('sent', 'failed'));
        $this->assertSame('sent', forkWaNextStatus('sent', 'nonsense'));
    }

    public function testWindow(): void
    {
        $now = 1765800000;
        $this->assertTrue(forkWaInWindow($now - 23 * 3600, $now));
        $this->assertFalse(forkWaInWindow($now - 25 * 3600, $now));
        $this->assertFalse(forkWaInWindow(null, $now));
    }

    public function testTextPayload(): void
    {
        $this->assertSame(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => '27821234567', 'type' => 'text', 'text' => ['preview_url' => false, 'body' => "Hi\nThere"]],
            forkWaTextPayload('27821234567', "Hi\nThere"));
    }

    public function testTemplatePayload(): void
    {
        $this->assertSame(['messaging_product' => 'whatsapp', 'to' => '27821234567', 'type' => 'template', 'template' => ['name' => 'ticket_update', 'language' => ['code' => 'en'],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'TCK-12']]]]]],
            forkWaTemplatePayload('27821234567', 'ticket_update', 'en', ['TCK-12']));
        $this->assertArrayNotHasKey('components', forkWaTemplatePayload('1', 'unknown_sender', 'en', [])['template']);
    }

    public function testTextCut(): void
    {
        $this->assertSame(4096, mb_strlen(forkWaTextCut(str_repeat('a', 5000))));
        $this->assertStringEndsWith('...', forkWaTextCut(str_repeat('a', 5000)));
        $this->assertSame('short', forkWaTextCut('short'));
    }

    public function testPickContact(): void
    {
        $a1 = ['contact_id' => 1, 'contact_client_id' => 10];
        $a2 = ['contact_id' => 2, 'contact_client_id' => 10];
        $b = ['contact_id' => 3, 'contact_client_id' => 20];
        $this->assertSame(['contact' => null, 'ambiguous' => false], forkWaPickContact([]));
        $this->assertSame(['contact' => $a1, 'ambiguous' => false], forkWaPickContact([$a1, $a2]), 'two contacts of one client - the first');
        $this->assertSame(['contact' => null, 'ambiguous' => true], forkWaPickContact([$a1, $b]), 'contacts at two clients - nobody guesses');
    }

    public function testAllowed(): void
    {
        $this->assertFalse(forkWaAllowed(null, false), 'off by default');
        $this->assertFalse(forkWaAllowed(['enabled' => 0, 'all_contacts' => 1], true));
        $this->assertTrue(forkWaAllowed(['enabled' => 1, 'all_contacts' => 1], false));
        $this->assertFalse(forkWaAllowed(['enabled' => 1, 'all_contacts' => 0], false));
        $this->assertTrue(forkWaAllowed(['enabled' => 1, 'all_contacts' => 0], true));
    }

    public function testMediaExtension(): void
    {
        $this->assertSame('jpg', forkWaMediaExtension('image/jpeg', ''));
        $this->assertSame('ogg', forkWaMediaExtension('audio/ogg', ''));
        $this->assertSame('pdf', forkWaMediaExtension('application/octet-stream', 'quote.PDF'));
        $this->assertSame('', forkWaMediaExtension('application/x-msdownload', 'evil.exe'));
    }
}
