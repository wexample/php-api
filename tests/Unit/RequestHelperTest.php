<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wexample\PhpApi\Helper\RequestHelper;

/**
 * What a path and its options are turned into, before any HTTP client reads it.
 */
class RequestHelperTest extends TestCase
{
    private const string BASE_URL = 'https://remote.test/api/v1/';

    public function testAPathIsResolvedAgainstTheBaseUrl(): void
    {
        $this->assertSame('https://remote.test/api/v1/things/7', $this->uri('things/7'));
        $this->assertSame('https://remote.test/api/v1/things/7', $this->uri('/things/7'));
        $this->assertSame('https://remote.test/api/v1/', $this->uri(''));
        $this->assertSame('https://remote.test/api/v1/things?page=2', $this->uri('things?page=2'));
        // An address of its own is asked as it is.
        $this->assertSame('https://elsewhere.test/file', $this->uri('https://elsewhere.test/file'));
    }

    public function testTheQueryOptionReplacesTheQueryOfThePath(): void
    {
        $this->assertSame(
            'https://remote.test/api/v1/things?page=2&name=a%20b&tags%5B0%5D=x',
            $this->uri('things?page=1', ['query' => ['page' => 2, 'name' => 'a b', 'tags' => ['x']]])
        );
        $this->assertSame('https://remote.test/api/v1/things?raw=1', $this->uri('things', ['query' => 'raw=1']));
    }

    public function testAJsonBodySaysItsTypeUnlessTheHeadersAlreadyDo(): void
    {
        $request = RequestHelper::create('POST', self::BASE_URL, 'things', [], ['json' => ['name' => 'a/b']]);

        $this->assertSame('{"name":"a\/b"}', (string) $request->getBody());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));

        $request = RequestHelper::create('POST', self::BASE_URL, 'things', ['content-type' => 'application/merge-patch+json'], ['json' => []]);

        $this->assertSame('application/merge-patch+json', $request->getHeaderLine('Content-Type'));
    }

    public function testFormFieldsAreSentAsAForm(): void
    {
        $request = RequestHelper::create('POST', self::BASE_URL, 'things', [], ['form_params' => ['name' => 'a b', 'ids' => [1, 2]]]);

        $this->assertSame('name=a+b&ids%5B0%5D=1&ids%5B1%5D=2', (string) $request->getBody());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
    }

    public function testAMultipartBodyDeclaresItsOwnBoundaryWhateverTheHeadersSay(): void
    {
        $request = RequestHelper::create('POST', self::BASE_URL, 'things', ['Content-Type' => 'application/json', 'Accept' => 'application/json'], [
            'multipart' => [
                ['name' => 'data', 'contents' => '{"a":1}'],
                ['name' => 'upload_0', 'contents' => 'file content', 'filename' => 'note.txt'],
            ],
        ]);

        $this->assertMatchesRegularExpression('#^multipart/form-data; boundary=\S+$#', $request->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));

        $body = (string) $request->getBody();
        $this->assertStringContainsString('name="data"', $body);
        $this->assertStringContainsString('name="upload_0"; filename="note.txt"', $body);
        $this->assertStringContainsString(substr($request->getHeaderLine('Content-Type'), strlen('multipart/form-data; boundary=')), $body);
    }

    public function testABodyIsSentAsItIs(): void
    {
        $request = RequestHelper::create('PUT', self::BASE_URL, 'things', ['Content-Type' => 'text/plain'], ['body' => 'raw text']);

        $this->assertSame('raw text', (string) $request->getBody());
        $this->assertSame('text/plain', $request->getHeaderLine('Content-Type'));
    }

    public function testAnOptionNoRequestIsDescribedByIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown request option "sink"');

        RequestHelper::create('GET', self::BASE_URL, 'file', [], ['sink' => '/tmp/file']);
    }

    public function testTwoOptionsSayingWhatIsSentAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"json", "body"');

        RequestHelper::create('POST', self::BASE_URL, 'things', [], ['json' => [], 'body' => '{}']);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function uri(
        string $path,
        array $options = []
    ): string {
        return (string) RequestHelper::create('GET', self::BASE_URL, $path, [], $options)->getUri();
    }
}
