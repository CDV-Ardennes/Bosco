<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands for Gotenberg in the tests that check the HTML of a PDF document (ADR 0032). It keeps the HTML and the names
 * of the files that the bundle sends, and answers with a small PDF named as Gotenberg names it. The tests of the real
 * exchange replay a record instead (#[UseRecord]).
 */
final class FakeGotenberg
{
    private ?string $html = null;

    /** @var list<string> */
    private array $fileNames = [];

    /**
     * Replaces the HTTP client of the bundle in the container of the test, before the first request.
     */
    public static function replace(ContainerInterface $container): self
    {
        $fake = new self();
        self::set($container, new MockHttpClient($fake->answer(...), 'http://gotenberg:3000'));

        return $fake;
    }

    /**
     * Makes Gotenberg fail: with an error status, or without an answer, as when the service is stopped.
     */
    public static function fail(ContainerInterface $container, bool $answers): void
    {
        $response = $answers
            ? new MockResponse('Chromium failed', ['http_code' => 500])
            : new MockResponse(info: ['error' => 'Could not resolve host: gotenberg']);
        self::set($container, new MockHttpClient($response, 'http://gotenberg:3000'));
    }

    public function html(): Crawler
    {
        if (null === $this->html) {
            throw new \LogicException('Gotenberg received no request.');
        }

        return new Crawler($this->html);
    }

    /**
     * @return list<string> the names of the files of the last request: the HTML, the stylesheets and the fonts
     */
    public function fileNames(): array
    {
        return $this->fileNames;
    }

    private static function set(ContainerInterface $container, MockHttpClient $client): void
    {
        if (!$container instanceof Container) {
            throw new \LogicException('The container of the test can\'t replace a service.');
        }
        $container->set('gotenberg.client', $client);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function answer(string $method, string $url, array $options): MockResponse
    {
        $body = '';
        $read = $options['body'];
        \assert($read instanceof \Closure);
        do {
            $chunk = $read(16_384);
            \assert(\is_string($chunk));
            $body .= $chunk;
        } while ('' !== $chunk);

        /** @var list<string> $headers */
        $headers = $options['headers'];
        $boundary = null;
        $fileName = 'result';
        foreach ($headers as $header) {
            if (preg_match('/^Content-Type: multipart\/form-data; boundary=(\S+)$/i', $header, $matches)) {
                $boundary = $matches[1];
            }
            if (preg_match('/^Gotenberg-Output-Filename: (.+)$/i', $header, $matches)) {
                $fileName = $matches[1];
            }
        }
        \assert(null !== $boundary);

        $this->html = null;
        $this->fileNames = [];
        foreach (explode('--'.$boundary, $body) as $part) {
            if (!preg_match('/filename="([^"]+)".*?\r\n\r\n(.*)\r\n$/s', $part, $matches)) {
                continue;
            }
            $this->fileNames[] = $matches[1];
            if ('index.html' === $matches[1]) {
                $this->html = $matches[2];
            }
        }

        return new MockResponse("%PDF-1.7\n%%EOF\n", ['response_headers' => [
            'Content-Type: application/pdf',
            'Content-Disposition: attachment; filename="'.$fileName.'.pdf"',
        ]]);
    }
}
