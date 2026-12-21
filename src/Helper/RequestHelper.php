<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Helper;

use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;

final class RequestHelper
{
    /** Headers of this request, over the client's own. */
    public const string OPTION_HEADERS = 'headers';

    /** The query of the address, replacing any the path carries: an array, or the string as it is sent. */
    public const string OPTION_QUERY = 'query';

    /** A value sent as a JSON body. */
    public const string OPTION_JSON = 'json';

    /** Fields sent as a form (`application/x-www-form-urlencoded`). */
    public const string OPTION_FORM_PARAMS = 'form_params';

    /** Parts sent as `multipart/form-data`: each `name` and `contents`, a `filename` and `headers` when it has some. */
    public const string OPTION_MULTIPART = 'multipart';

    /** The body as it is sent: a string, an open resource or a stream. */
    public const string OPTION_BODY = 'body';

    /** Seconds this request may take, over the client's options. */
    public const string OPTION_TIMEOUT = 'timeout';

    /** Seconds this request may take to connect, over the client's options. */
    public const string OPTION_CONNECT_TIMEOUT = 'connect_timeout';

    /** What a request is described by. */
    public const array OPTIONS = [
        self::OPTION_HEADERS,
        self::OPTION_QUERY,
        self::OPTION_JSON,
        self::OPTION_FORM_PARAMS,
        self::OPTION_MULTIPART,
        self::OPTION_BODY,
        self::OPTION_TIMEOUT,
        self::OPTION_CONNECT_TIMEOUT,
    ];

    /** The options saying what is sent: one at most. */
    private const array BODY_OPTIONS = [
        self::OPTION_JSON,
        self::OPTION_FORM_PARAMS,
        self::OPTION_MULTIPART,
        self::OPTION_BODY,
    ];

    private const string HEADER_CONTENT_TYPE = 'Content-Type';

    /**
     * The request a path and its options describe, the path resolved against
     * the base URL as a link is against its page.
     *
     * @param array<string, string|string[]> $headers already merged: the client's own, then the request's
     * @param array<string, mixed>           $options
     *
     * @throws InvalidArgumentException for an option no request is described by, or two saying what is sent
     */
    public static function create(
        string $method,
        string $baseUrl,
        string $path,
        array $headers = [],
        array $options = []
    ): RequestInterface {
        $unknown = array_diff(array_keys($options), self::OPTIONS);

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown request option "%s": a request is described by %s.', implode('", "', $unknown), implode(', ', self::OPTIONS)));
        }

        $bodyOptions = array_keys(array_filter(
            array_intersect_key($options, array_flip(self::BODY_OPTIONS)),
            static fn (mixed $value): bool => $value !== null
        ));

        if (count($bodyOptions) > 1) {
            throw new InvalidArgumentException(sprintf('The options "%s" each say what is sent: a request takes one.', implode('", "', $bodyOptions)));
        }

        $uri = UriResolver::resolve(new Uri($baseUrl), new Uri(ltrim($path, '/')));

        if (isset($options[self::OPTION_QUERY])) {
            $query = $options[self::OPTION_QUERY];
            $uri = $uri->withQuery(is_array($query) ? http_build_query($query, '', '&', PHP_QUERY_RFC3986) : (string) $query);
        }

        $body = null;

        switch ($bodyOptions[0] ?? null) {
            case self::OPTION_JSON:
                $body = json_encode($options[self::OPTION_JSON], JSON_THROW_ON_ERROR);
                $headers = self::withDefaultContentType($headers, 'application/json');

                break;
            case self::OPTION_FORM_PARAMS:
                $body = http_build_query($options[self::OPTION_FORM_PARAMS], '', '&');
                $headers = self::withDefaultContentType($headers, 'application/x-www-form-urlencoded');

                break;
            case self::OPTION_MULTIPART:
                $body = new MultipartStream($options[self::OPTION_MULTIPART]);
                // The boundary is the body's own: a Content-Type set for every request — a default
                // application/json — would declare another body than the one sent.
                $headers = self::withoutContentType($headers);
                $headers[self::HEADER_CONTENT_TYPE] = 'multipart/form-data; boundary=' . $body->getBoundary();

                break;
            case self::OPTION_BODY:
                $body = Utils::streamFor($options[self::OPTION_BODY]);

                break;
        }

        return new Request($method, $uri, $headers, $body);
    }

    /**
     * @param array<string, string|string[]> $headers
     *
     * @return array<string, string|string[]>
     */
    private static function withDefaultContentType(
        array $headers,
        string $contentType
    ): array {
        foreach (array_keys($headers) as $name) {
            if (strcasecmp((string) $name, self::HEADER_CONTENT_TYPE) === 0) {
                return $headers;
            }
        }

        return $headers + [self::HEADER_CONTENT_TYPE => $contentType];
    }

    /**
     * @param array<string, string|string[]> $headers
     *
     * @return array<string, string|string[]>
     */
    private static function withoutContentType(array $headers): array
    {
        return array_filter(
            $headers,
            static fn (int|string $name): bool => strcasecmp((string) $name, self::HEADER_CONTENT_TYPE) !== 0,
            ARRAY_FILTER_USE_KEY
        );
    }
}
