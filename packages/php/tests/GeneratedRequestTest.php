<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Tests;

use KrestonBulmar\FakturiraneBg\Generated\Api\CompaniesApi;
use KrestonBulmar\FakturiraneBg\Generated\Api\DocumentsApi;
use KrestonBulmar\FakturiraneBg\Generated\Configuration;
use KrestonBulmar\FakturiraneBg\Generated\Model\CreateDocumentBatchDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentBatchItemDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentBatchSendDto;
use PHPUnit\Framework\TestCase;

/**
 * Smoke test: the generated client builds requests with the right method, path and body.
 */
final class GeneratedRequestTest extends TestCase
{
    private Configuration $config;

    protected function setUp(): void
    {
        $this->config = (new Configuration())
            ->setHost('https://fakturirane.bg')
            ->setAccessToken('pt_test_token');
    }

    public function testListCompanies(): void
    {
        $request = (new CompaniesApi(null, $this->config))->companiesRequest(limit: 20, offset: 40);

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/api/v2/companies', $request->getUri()->getPath());
        self::assertSame('limit=20&offset=40', $request->getUri()->getQuery());
        self::assertSame('Bearer pt_test_token', $request->getHeaderLine('Authorization'));
    }

    public function testListDocuments(): void
    {
        $request = (new DocumentsApi(null, $this->config))->documentsIndexRequest(
            5,
            direction: 'out',
            types: ['1', '2'],
            limit: 50,
        );

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/api/v2/companies/5/documents', $request->getUri()->getPath());
        parse_str($request->getUri()->getQuery(), $query);
        self::assertSame(['direction' => 'out', 'types' => ['1', '2'], 'limit' => '50'], $query);
    }

    public function testShowDocument(): void
    {
        $request = (new DocumentsApi(null, $this->config))->documentsShowRequest(5, 42);

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/api/v2/companies/5/documents/42', $request->getUri()->getPath());
    }

    public function testCreateDocumentBatch(): void
    {
        $batch = new CreateDocumentBatchDto([
            'documents' => [new DocumentBatchItemDto([
                'document' => Fixtures::saveRequest()->setOperationKey('11111111-1111-4111-8111-111111111111'),
                'email' => 'client@example.com',
            ])],
            'send' => new DocumentBatchSendDto(['types' => ['original']]),
        ]);

        $request = (new DocumentsApi(null, $this->config))->documentsBatchRequest(5, $batch);

        self::assertSame('POST', $request->getMethod());
        self::assertSame('/api/v2/companies/5/documents/batch', $request->getUri()->getPath());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $body = json_decode((string) $request->getBody(), true);
        self::assertIsArray($body);
        self::assertSame('client@example.com', $body['documents'][0]['email']);
        self::assertSame('11111111-1111-4111-8111-111111111111', $body['documents'][0]['document']['operationKey']);
        self::assertSame('2026-10-30', $body['documents'][0]['document']['input']['header']['invoiceDate']);
        self::assertSame(['original'], $body['send']['types']);
    }
}
