<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests\support;

/**
 * The terminology server, faked where the module meets HTTP: curl.php sends the module's curl calls here.
 *
 * Canned replies must use invented codes and terms (ADR-0008).
 */
final class FakeTerminologyServer
{
    private static ?self $current = null;

    /** @var list<array<int, mixed>> the curl options of each request, in order, by CURLOPT_ constant */
    private array $requests = [];

    /** @var list<array{errno: int, status: int, body: string}> */
    private array $outcomes = [];

    public function __construct()
    {
        self::$current = $this;
    }

    /** With no server in the test, requests still can't leave the machine: there is just nothing listening. */
    public static function current(): self
    {
        return self::$current ??= new self();
    }

    /** Answers the next request that has no answer yet. */
    public function willReply(int $status, string $body): void
    {
        $this->outcomes[] = ['errno' => CURLE_OK, 'status' => $status, 'body' => $body];
    }

    public function willTimeOut(): void
    {
        $this->outcomes[] = ['errno' => CURLE_OPERATION_TIMEDOUT, 'status' => 0, 'body' => ''];
    }

    /** How many answers no request has used. A test that leaves any didn't test what it set up. */
    public function unusedAnswers(): int
    {
        return count($this->outcomes);
    }

    /** @return list<array<int, mixed>> */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * @param array<int, mixed> $options
     * @return array{errno: int, status: int, body: string} a refused connection when no answer is left
     */
    public function receive(array $options): array
    {
        $this->requests[] = $options;
        return array_shift($this->outcomes) ?? ['errno' => CURLE_COULDNT_CONNECT, 'status' => 0, 'body' => ''];
    }
}
