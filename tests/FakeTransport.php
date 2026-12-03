<?php

namespace DazzaDev\LaravelSifenPy\Tests;

use DazzaDev\SifenSender\Transport\Transport;

/**
 * Transport that records requests and answers with the queued responses in order.
 */
class FakeTransport implements Transport
{
    /**
     * @var string[]
     */
    public array $requests = [];

    /**
     * @param  string[]  $responses
     */
    public function __construct(private array $responses) {}

    /**
     * Record the request and return the next response
     */
    public function post(string $url, string $body): string
    {
        $this->requests[] = $body;

        return array_shift($this->responses) ?? '';
    }
}
