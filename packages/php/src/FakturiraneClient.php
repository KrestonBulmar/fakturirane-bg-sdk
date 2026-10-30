<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use InvalidArgumentException;
use KrestonBulmar\FakturiraneBg\Generated\Api\CompaniesApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\ContractorsApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\CountriesApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\CurrenciesApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\DocumentEmailBatchesApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\DocumentsApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\GoodsApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\OwnedApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\ReportsApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\UnitsApi;
use KrestonBulmar\FakturiraneBg\Generated\Configuration;
use KrestonBulmar\FakturiraneBg\Generated\Model\CreateDocumentBatchDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEditorSaveRequestDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEditorStore201Response;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEditorUpdate200Response;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentsBatch200Response;
use KrestonBulmar\FakturiraneBg\Generated\ObjectSerializer;
use KrestonBulmar\FakturiraneBg\Internal\FailureMiddleware;
use KrestonBulmar\FakturiraneBg\Internal\RetryMiddleware;
use Psr\Http\Message\ResponseInterface;
use UnexpectedValueException;

/**
 * Entry point of the SDK: the generated API classes, preconfigured with the
 * personal token, bounded retries and typed exceptions, plus document writes
 * that fill a missing operation key.
 *
 * Failures are thrown as KrestonBulmar\FakturiraneBg\Exception\ApiException
 * subclasses, or TransportException when no response arrived.
 */
final class FakturiraneClient
{
    public const DEFAULT_BASE_URL = 'https://fakturirane.bg';

    private const USER_AGENT = 'krestonbulmar/fakturirane-bg PHP SDK';

    private readonly ClientInterface $http;

    private readonly Configuration $config;

    private ?RateLimit $lastRateLimit = null;

    /** @var array<class-string, object> */
    private array $apis = [];

    /**
     * @param string $token personal API token (`pt_…`)
     * @param string $baseUrl API origin, without `/api/v2`
     * @param RetryPolicy|null $retryPolicy bounds for automatic retries of 429/503 (default: new RetryPolicy())
     * @param string|null $language `Accept-Language` for messages, e.g. `en` (the API defaults to Bulgarian)
     * @param callable|null $handler Guzzle handler (transport); defaults to curl or PHP streams
     * @param array<string, mixed> $httpOptions additional Guzzle request options (timeout, proxy, verify, ...)
     */
    public function __construct(
        string $token,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?RetryPolicy $retryPolicy = null,
        ?string $language = null,
        ?callable $handler = null,
        array $httpOptions = [],
    ) {
        if (trim($token) === '') {
            throw new InvalidArgumentException('A personal API token is required.');
        }

        // Middleware pushed later runs closer to the transport: failures are mapped only
        // after the retry middleware has given up, and the rate limit is read from every
        // attempt, retried ones included.
        $stack = HandlerStack::create($handler);
        $stack->remove('http_errors');
        $stack->push(new FailureMiddleware(), 'fakturirane_failures');
        $stack->push(new RetryMiddleware($retryPolicy ?? new RetryPolicy()), 'fakturirane_retry');
        $stack->push(
            Middleware::mapResponse(function (ResponseInterface $response): ResponseInterface {
                $this->lastRateLimit = RateLimit::fromResponse($response) ?? $this->lastRateLimit;

                return $response;
            }),
            'fakturirane_rate_limit',
        );

        $headers = $language !== null ? ['Accept-Language' => $language] : [];

        $this->http = new Client(array_replace(
            ['connect_timeout' => 10, 'timeout' => 120, 'headers' => $headers],
            $httpOptions,
            ['handler' => $stack, 'http_errors' => false],
        ));

        $this->config = (new Configuration())
            ->setAccessToken($token)
            ->setHost(rtrim($baseUrl, '/'))
            ->setUserAgent(self::USER_AGENT);

        // Every date in API v2 is a calendar date (there is no date-time field), but the
        // generated serializer formats \DateTime query and path values with ATOM.
        ObjectSerializer::setDateTimeFormat('Y-m-d');
    }

    /**
     * Creates a document. A missing operation key is generated and set on $request,
     * so the same request object can be sent again safely.
     */
    public function createDocument(
        int $companyId,
        DocumentEditorSaveRequestDto $request,
    ): DocumentEditorStore201Response {
        self::ensureOperationKey($request);

        return self::expect(
            DocumentEditorStore201Response::class,
            $this->documents()->documentEditorStore($companyId, $request),
        );
    }

    /**
     * Updates a document based on `expectedRevision`. A missing operation key is
     * generated and set on $request.
     */
    public function updateDocument(
        int $companyId,
        int $documentId,
        DocumentEditorSaveRequestDto $request,
    ): DocumentEditorUpdate200Response {
        self::ensureOperationKey($request);

        return self::expect(
            DocumentEditorUpdate200Response::class,
            $this->documents()->documentEditorUpdate($companyId, $documentId, $request),
        );
    }

    /**
     * Creates up to 100 documents and optionally emails them. Missing operation keys
     * are generated and set on the batch items; repeat the same batch object to
     * finish documents reported as `unknown` or `not_processed`.
     */
    public function createDocumentBatch(int $companyId, CreateDocumentBatchDto $batch): DocumentsBatch200Response
    {
        foreach ($batch->getDocuments() as $item) {
            self::ensureOperationKey($item->getDocument());
        }

        return self::expect(
            DocumentsBatch200Response::class,
            $this->documents()->documentsBatch($companyId, $batch),
        );
    }

    /**
     * The `RateLimit-*` headers of the latest response that carried all three, or null
     * until one did.
     */
    public function lastRateLimit(): ?RateLimit
    {
        return $this->lastRateLimit;
    }

    public function companies(): CompaniesApi
    {
        return $this->api(CompaniesApi::class);
    }

    public function contractors(): ContractorsApi
    {
        return $this->api(ContractorsApi::class);
    }

    public function countries(): CountriesApi
    {
        return $this->api(CountriesApi::class);
    }

    public function currencies(): CurrenciesApi
    {
        return $this->api(CurrenciesApi::class);
    }

    public function documentEmailBatches(): DocumentEmailBatchesApi
    {
        return $this->api(DocumentEmailBatchesApi::class);
    }

    public function documents(): DocumentsApi
    {
        return $this->api(DocumentsApi::class);
    }

    public function goods(): GoodsApi
    {
        return $this->api(GoodsApi::class);
    }

    public function owned(): OwnedApi
    {
        return $this->api(OwnedApi::class);
    }

    public function reports(): ReportsApi
    {
        return $this->api(ReportsApi::class);
    }

    public function units(): UnitsApi
    {
        return $this->api(UnitsApi::class);
    }

    private static function ensureOperationKey(DocumentEditorSaveRequestDto $request): void
    {
        $key = $request['operationKey'] ?? null;

        if (!is_string($key) || $key === '') {
            $request->setOperationKey(OperationKey::generate());
        }
    }

    /**
     * Failure responses are thrown by the failure middleware, so a returned value is
     * always the success model of the operation.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function expect(string $class, mixed $response): object
    {
        if (!$response instanceof $class) {
            throw new UnexpectedValueException(sprintf('Expected %s from the API.', $class));
        }

        return $response;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function api(string $class): object
    {
        $api = $this->apis[$class] ??= new $class($this->http, $this->config);
        assert($api instanceof $class);

        return $api;
    }
}
