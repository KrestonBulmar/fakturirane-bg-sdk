<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Tests;

use DateTime;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use KrestonBulmar\FakturiraneBg\Exception\ApiException;
use KrestonBulmar\FakturiraneBg\Exception\AuthenticationException;
use KrestonBulmar\FakturiraneBg\Exception\ConflictException;
use KrestonBulmar\FakturiraneBg\Exception\ForbiddenException;
use KrestonBulmar\FakturiraneBg\Exception\NotFoundException;
use KrestonBulmar\FakturiraneBg\Exception\RateLimitException;
use KrestonBulmar\FakturiraneBg\Exception\ServerException;
use KrestonBulmar\FakturiraneBg\Exception\TransportException;
use KrestonBulmar\FakturiraneBg\Exception\ValidationException;
use KrestonBulmar\FakturiraneBg\FakturiraneClient;
use KrestonBulmar\FakturiraneBg\Generated\Model\CreateDocumentBatchDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\CreateDocumentEmailBatchDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentBatchItemDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEditorSaveRequestDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEmailRecipientDto;
use KrestonBulmar\FakturiraneBg\Internal\RetryMiddleware;
use KrestonBulmar\FakturiraneBg\RateLimit;
use KrestonBulmar\FakturiraneBg\RetryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FakturiraneClientTest extends TestCase
{
    private const TOKEN = 'pt_test_token';
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /** @var list<float> */
    private array $sleeps = [];

    public function testSendsBearerTokenToTheConfiguredBaseUrl(): void
    {
        $handler = new RecordingHandler([self::json(200, self::listBody())]);

        $this->client($handler, baseUrl: 'https://staging.example.test/')->documents()->documentsIndex(5, limit: 10);

        $request = $handler->requests[0];
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
        self::assertSame('GET', $request->getMethod());
        self::assertSame(
            'https://staging.example.test/api/v2/companies/5/documents?limit=10',
            (string) $request->getUri(),
        );
        self::assertSame('en', $request->getHeaderLine('Accept-Language'));
        self::assertStringContainsString('fakturirane-bg', $request->getHeaderLine('User-Agent'));
    }

    public function testSendsDateQueryValuesAsCalendarDates(): void
    {
        $handler = new RecordingHandler([self::json(200, self::listBody())]);

        $this->client($handler)->documents()->documentsIndex(5, date_from: new DateTime('2026-01-01 15:30'));

        self::assertSame('date_from=2026-01-01', $handler->requests[0]->getUri()->getQuery());
    }

    public function testFillsAMissingOperationKeyOnCreate(): void
    {
        $handler = new RecordingHandler([self::json(201, self::savedBody())]);
        $request = self::saveRequest();

        $response = $this->client($handler)->createDocument(5, $request);

        $body = $handler->jsonBody(0);
        self::assertMatchesRegularExpression(self::UUID_V4, $body['operationKey']);
        self::assertSame($request->getOperationKey(), $body['operationKey']);
        self::assertSame(42, $response->getData()->getId());
        self::assertSame('POST', $handler->requests[0]->getMethod());
        self::assertSame('/api/v2/companies/5/documents', $handler->requests[0]->getUri()->getPath());
        self::assertNull($body['expectedRevision']);
        self::assertSame([], $body['input']['lineMetadata']);
    }

    public function testKeepsTheCallersOperationKeyOnUpdate(): void
    {
        $handler = new RecordingHandler([self::json(200, self::savedBody())]);
        $request = self::saveRequest()
            ->setOperationKey('0b6f2a3c-5d1e-4f7a-9b8c-1d2e3f4a5b6c')
            ->setExpectedRevision(3);

        $this->client($handler)->updateDocument(5, 42, $request);

        self::assertSame('PUT', $handler->requests[0]->getMethod());
        self::assertSame('0b6f2a3c-5d1e-4f7a-9b8c-1d2e3f4a5b6c', $handler->jsonBody(0)['operationKey']);
    }

    public function testFillsOnlyTheMissingOperationKeysOfABatch(): void
    {
        $handler = new RecordingHandler([self::json(200, self::batchBody())]);
        $batch = new CreateDocumentBatchDto([
            'documents' => [
                new DocumentBatchItemDto([
                    'document' => self::saveRequest()->setOperationKey('11111111-1111-4111-8111-111111111111'),
                ]),
                new DocumentBatchItemDto(['document' => self::saveRequest(), 'email' => 'client@example.com']),
            ],
        ]);

        $this->client($handler)->createDocumentBatch(5, $batch);

        $documents = $handler->jsonBody(0)['documents'];
        self::assertSame('11111111-1111-4111-8111-111111111111', $documents[0]['document']['operationKey']);
        self::assertMatchesRegularExpression(self::UUID_V4, $documents[1]['document']['operationKey']);
        self::assertNotSame($documents[0]['document']['operationKey'], $documents[1]['document']['operationKey']);
        self::assertSame('/api/v2/companies/5/documents/batch', $handler->requests[0]->getUri()->getPath());
    }

    public function testRepeatsAReadAfter429HonoringRetryAfter(): void
    {
        $handler = new RecordingHandler([
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), ['Retry-After' => '2']),
            self::json(200, self::listBody()),
        ]);

        $this->client($handler)->documents()->documentsIndex(5);

        self::assertCount(2, $handler->requests);
        self::assertSame([2.0], $this->sleeps);
    }

    public function testRepeatsAKeyedWriteAfter503WithTheSameOperationKey(): void
    {
        $handler = new RecordingHandler([
            self::json(503, self::failure('unavailable', 'temporarily_unavailable'), ['Retry-After' => '1']),
            self::json(201, self::savedBody()),
        ]);

        $this->client($handler)->createDocument(5, self::saveRequest());

        self::assertCount(2, $handler->requests);
        self::assertSame($handler->jsonBody(0)['operationKey'], $handler->jsonBody(1)['operationKey']);
        self::assertSame([1.0], $this->sleeps);
    }

    public function testRepeatsABatchWhoseDocumentsAllCarryOperationKeys(): void
    {
        $handler = new RecordingHandler([
            self::json(503, self::failure('unavailable', 'temporarily_unavailable'), ['Retry-After' => '1']),
            self::json(200, self::batchBody()),
        ]);
        $batch = new CreateDocumentBatchDto([
            'documents' => [new DocumentBatchItemDto(['document' => self::saveRequest()])],
        ]);

        $this->client($handler)->createDocumentBatch(5, $batch);

        self::assertCount(2, $handler->requests);
        self::assertSame($handler->jsonBody(0), $handler->jsonBody(1));
        self::assertSame([1.0], $this->sleeps);
    }

    public function testNeverRepeatsAWriteWithoutOperationKeys(): void
    {
        $handler = new RecordingHandler([
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), ['Retry-After' => '1']),
            self::json(202, ['success' => true]),
        ]);

        try {
            $this->client($handler)->documentEmailBatches()->documentEmailBatchesCreate(5, self::emailBatch());
            self::fail('Expected a RateLimitException.');
        } catch (RateLimitException $exception) {
            self::assertSame(429, $exception->statusCode);
            self::assertSame('rate_limited', $exception->kind);
            self::assertSame(1, $exception->retryAfter);
        }

        self::assertCount(1, $handler->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testNeverRepeatsOtherMethodsWithoutOperationKeys(): void
    {
        $handler = new RecordingHandler([self::json(503, ''), self::json(200, '')]);
        $stack = HandlerStack::create($handler);
        $stack->push(new RetryMiddleware(new RetryPolicy(sleep: function (float $seconds): void {
            $this->sleeps[] = $seconds;
        })));

        $response = (new Client(['handler' => $stack, 'http_errors' => false]))
            ->request('OPTIONS', 'https://fakturirane.bg/api/v2/countries');

        self::assertSame(503, $response->getStatusCode());
        self::assertCount(1, $handler->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testDoesNotWaitLongerThanTheTotalDelayBudget(): void
    {
        $handler = new RecordingHandler([
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), ['Retry-After' => '120']),
        ]);

        try {
            $this->client($handler)->documents()->documentsIndex(5);
            self::fail('Expected a RateLimitException.');
        } catch (RateLimitException $exception) {
            self::assertSame(429, $exception->statusCode);
            self::assertSame(120, $exception->retryAfter);
        }

        self::assertCount(1, $handler->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testCountsEveryWaitAgainstTheTotalDelayBudget(): void
    {
        $tooMany = self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), ['Retry-After' => '20']);
        $handler = new RecordingHandler([$tooMany, $tooMany, self::json(200, self::listBody())]);

        try {
            $this->client($handler)->documents()->documentsIndex(5);
            self::fail('Expected a RateLimitException.');
        } catch (RateLimitException $exception) {
            self::assertSame(20, $exception->retryAfter);
        }

        self::assertCount(2, $handler->requests);
        self::assertSame([20.0], $this->sleeps);
    }

    public function testStopsAfterTheDefaultNumberOfAttempts(): void
    {
        $tooMany = self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'));
        $handler = new RecordingHandler([$tooMany, $tooMany, $tooMany, self::json(200, self::listBody())]);

        $this->expectException(RateLimitException::class);

        try {
            $this->client($handler)->documents()->documentsIndex(5);
        } finally {
            self::assertCount(3, $handler->requests);
            self::assertSame([1.0, 1.0], $this->sleeps);
        }
    }

    public function testStopsAfterTheConfiguredNumberOfAttempts(): void
    {
        $unavailable = self::json(503, self::failure('unavailable', 'temporarily_unavailable'));
        $handler = new RecordingHandler([$unavailable, $unavailable, $unavailable]);

        try {
            $this->client($handler, retryPolicy: $this->retryPolicy(maxAttempts: 2, defaultDelaySeconds: 0.05))
                ->documents()
                ->documentsIndex(5);
            self::fail('Expected a ServerException.');
        } catch (ServerException $exception) {
            self::assertSame(503, $exception->statusCode);
            self::assertSame('unavailable', $exception->kind);
        }

        self::assertCount(2, $handler->requests);
        self::assertSame([0.05], $this->sleeps);
    }

    public function testDoesNotRetryWhenRetriesAreDisabled(): void
    {
        $handler = new RecordingHandler([
            self::json(503, self::failure('unavailable', 'temporarily_unavailable')),
            self::json(200, self::listBody()),
        ]);

        $this->expectException(ServerException::class);

        try {
            $this->client($handler, retryPolicy: RetryPolicy::disabled())->documents()->documentsIndex(5);
        } finally {
            self::assertCount(1, $handler->requests);
        }
    }

    public function testDoesNotRetryOtherFailures(): void
    {
        $handler = new RecordingHandler([
            self::json(500, self::failure('internal', 'internal_error')),
            self::json(200, self::listBody()),
        ]);

        try {
            $this->client($handler)->documents()->documentsIndex(5);
            self::fail('Expected a ServerException.');
        } catch (ServerException $exception) {
            self::assertSame('internal', $exception->kind);
        }

        self::assertCount(1, $handler->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testRejectsInvalidRetryBounds(): void
    {
        try {
            new RetryPolicy(maxAttempts: 0);
            self::fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('maxAttempts', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('negative');

        new RetryPolicy(defaultDelaySeconds: -1);
    }

    public function testExposesTheLatestCompleteRateLimitHeaders(): void
    {
        $handler = new RecordingHandler([
            self::json(200, self::listBody(), [
                'RateLimit-Limit' => '120',
                'RateLimit-Remaining' => '119',
                'RateLimit-Reset' => '42',
            ]),
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), [
                'RateLimit-Limit' => '120',
                'RateLimit-Remaining' => '0',
                'RateLimit-Reset' => '5',
                'Retry-After' => '5',
            ]),
            self::json(200, self::listBody(), ['RateLimit-Remaining' => '7']),
        ]);
        $client = $this->client($handler);

        self::assertNull($client->lastRateLimit());

        $client->documents()->documentsIndex(5);
        self::assertEquals(new RateLimit(120, 119, 42), $client->lastRateLimit());

        try {
            $client->documentEmailBatches()->documentEmailBatchesCreate(5, self::emailBatch());
            self::fail('Expected a RateLimitException.');
        } catch (RateLimitException) {
        }

        self::assertEquals(new RateLimit(120, 0, 5), $client->lastRateLimit());

        $client->documents()->documentsIndex(5);
        self::assertEquals(new RateLimit(120, 0, 5), $client->lastRateLimit());
    }

    public function testExposesTheRateLimitOfARetriedRead(): void
    {
        $handler = new RecordingHandler([
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded'), ['Retry-After' => '2']),
            self::json(200, self::listBody(), [
                'RateLimit-Limit' => '120',
                'RateLimit-Remaining' => '119',
                'RateLimit-Reset' => '60',
            ]),
        ]);
        $client = $this->client($handler);

        $client->documents()->documentsIndex(5);

        self::assertCount(2, $handler->requests);
        self::assertSame([2.0], $this->sleeps);
        self::assertEquals(new RateLimit(120, 119, 60), $client->lastRateLimit());
    }

    public function testUsesTheDefaultTimeouts(): void
    {
        $handler = new RecordingHandler([self::json(200, self::listBody())]);

        $this->client($handler)->documents()->documentsIndex(5);

        self::assertSame(10, $handler->options[0]['connect_timeout']);
        self::assertSame(120, $handler->options[0]['timeout']);
    }

    public function testOverridesTheTimeoutsThroughTheClientOptions(): void
    {
        $handler = new RecordingHandler([self::json(200, self::listBody())]);
        $client = new FakturiraneClient(
            self::TOKEN,
            handler: $handler,
            httpOptions: ['connect_timeout' => 5, 'timeout' => 30],
        );

        $client->documents()->documentsIndex(5);

        self::assertSame(5, $handler->options[0]['connect_timeout']);
        self::assertSame(30, $handler->options[0]['timeout']);
    }

    public function testMapsTheFailureBodyToATypedException(): void
    {
        $body = self::failure('validation', 'document_validation_failed') + [
            'errors' => [['field' => 'input.header.invoiceDate', 'message' => 'Invalid date.', 'code' => 'date']],
        ];
        $handler = new RecordingHandler([self::json(422, $body)]);

        try {
            $this->client($handler)->createDocument(5, self::saveRequest());
            self::fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            self::assertSame(422, $exception->statusCode);
            self::assertSame('validation', $exception->kind);
            self::assertSame('document_validation_failed', $exception->errorCode);
            self::assertSame('trace-123', $exception->traceReference);
            self::assertSame('Refused.', $exception->getMessage());
            self::assertCount(1, $exception->errors);
            self::assertSame('input.header.invoiceDate', $exception->errors[0]->field);
            self::assertSame('Invalid date.', $exception->errors[0]->message);
            self::assertSame('date', $exception->errors[0]->code);
        }
    }

    /**
     * @return iterable<string, array{int, array<string, mixed>|string, class-string<ApiException>}>
     */
    public static function failures(): iterable
    {
        yield 'malformed request' => [
            400,
            self::failure('malformed_request', 'malformed_json'),
            ValidationException::class,
        ];
        yield 'unauthenticated' => [
            401,
            self::failure('unauthenticated', 'token_invalid'),
            AuthenticationException::class,
        ];
        yield 'forbidden' => [403, self::failure('forbidden', 'right_missing'), ForbiddenException::class];
        yield 'not found' => [404, self::failure('not_found', 'document_not_found'), NotFoundException::class];
        yield 'conflict' => [409, self::failure('conflict', 'revision_conflict'), ConflictException::class];
        yield 'internal' => [500, self::failure('internal', 'internal_error'), ServerException::class];
        yield 'non-JSON gateway failure' => [502, '<html>Bad gateway</html>', ServerException::class];
    }

    /**
     * @param array<string, mixed>|string $body
     * @param class-string<ApiException> $expected
     */
    #[DataProvider('failures')]
    public function testMapsEachFailureFamily(int $status, array|string $body, string $expected): void
    {
        $handler = new RecordingHandler([self::json($status, $body)]);

        try {
            $this->client($handler)->documents()->documentsShow(5, 42);
            self::fail('Expected ' . $expected);
        } catch (ApiException $exception) {
            self::assertInstanceOf($expected, $exception);
            self::assertSame($status, $exception->statusCode);
        }

        self::assertCount(1, $handler->requests);
    }

    public function testReadsRetryAfterFromTheBodyWithoutTheHeader(): void
    {
        $handler = new RecordingHandler([
            self::json(429, self::failure('rate_limited', 'rate_limit_exceeded') + ['retry_after' => 7]),
        ]);

        try {
            $this->client($handler, retryPolicy: RetryPolicy::disabled())->documents()->documentsIndex(5);
            self::fail('Expected a RateLimitException.');
        } catch (RateLimitException $exception) {
            self::assertSame(7, $exception->retryAfter);
        }
    }

    public function testReportsAMissingResponseAsATransportFailure(): void
    {
        $handler = new RecordingHandler([
            new ConnectException('Connection refused', new Request('GET', 'https://fakturirane.bg')),
        ]);

        $this->expectException(TransportException::class);

        $this->client($handler)->documents()->documentsIndex(5);
    }

    private function client(
        RecordingHandler $handler,
        string $baseUrl = FakturiraneClient::DEFAULT_BASE_URL,
        ?RetryPolicy $retryPolicy = null,
    ): FakturiraneClient {
        return new FakturiraneClient(self::TOKEN, $baseUrl, $retryPolicy ?? $this->retryPolicy(), 'en', $handler);
    }

    /**
     * The default retry policy, recording its waits instead of sleeping.
     */
    private function retryPolicy(int $maxAttempts = 3, float $defaultDelaySeconds = 1.0): RetryPolicy
    {
        return new RetryPolicy(
            maxAttempts: $maxAttempts,
            defaultDelaySeconds: $defaultDelaySeconds,
            sleep: function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        );
    }

    private static function emailBatch(): CreateDocumentEmailBatchDto
    {
        return new CreateDocumentEmailBatchDto([
            'documents' => [new DocumentEmailRecipientDto(['id' => 7])],
            'types' => ['original'],
        ]);
    }

    private static function saveRequest(): DocumentEditorSaveRequestDto
    {
        return Fixtures::saveRequest();
    }

    /**
     * @param array<string, mixed>|string $body
     * @param array<string, string> $headers
     */
    private static function json(int $status, array|string $body, array $headers = []): Response
    {
        $encoded = is_string($body) ? $body : (string) json_encode($body);

        return new Response($status, ['Content-Type' => 'application/json'] + $headers, $encoded);
    }

    /**
     * @return array<string, mixed>
     */
    private static function failure(string $kind, string $errorCode): array
    {
        return [
            'success' => false,
            'error' => 'Refused.',
            'error_code' => $errorCode,
            'kind' => $kind,
            'trace_reference' => 'trace-123',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function listBody(): array
    {
        return ['success' => true, 'data' => [], 'count' => 0, 'filtered' => 0];
    }

    /**
     * @return array<string, mixed>
     */
    private static function savedBody(): array
    {
        return ['success' => true, 'data' => ['id' => 42, 'direction' => 'out']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function batchBody(): array
    {
        return ['success' => true, 'data' => ['documents' => [], 'limits' => null]];
    }
}
