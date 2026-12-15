<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeTerminologyServer;
use PHPUnit\Framework\TestCase;

/**
 * Checks the fake itself, until the module sends requests of its own. It sits in the module's namespace
 * because that is where curl is replaced.
 */
final class FakeTerminologyServerTest extends TestCase
{
    public function testAnswersRequestsInOrderAndRecordsThem(): void
    {
        $server = new FakeTerminologyServer();
        $server->willReply(404, '{"resourceType":"OperationOutcome"}');
        $server->willTimeOut();

        self::assertSame(['{"resourceType":"OperationOutcome"}', 404, CURLE_OK], $this->get('https://example.org/a'));
        self::assertSame([false, 0, CURLE_OPERATION_TIMEDOUT], $this->get('https://example.org/b'));
        self::assertSame(
            ['https://example.org/a', 'https://example.org/b'],
            array_column($server->requests(), CURLOPT_URL)
        );
    }

    public function testRefusesConnectionsItHasNoAnswerFor(): void
    {
        new FakeTerminologyServer();

        self::assertSame([false, 0, CURLE_COULDNT_CONNECT], $this->get('https://example.org/'));
    }

    /** @return array{string|false, int, int} body, HTTP status and curl error number */
    private function get(string $url): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true]);
        $body = curl_exec($handle);
        return [$body, curl_getinfo($handle, CURLINFO_RESPONSE_CODE), curl_errno($handle)];
    }
}
