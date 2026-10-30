<?php

/**
 * The README examples, analysed by PHPStan (`composer analyse`) and kept in step by
 * tests/ReadmeTest.php.
 *
 * Every PHP block of README.md must appear here verbatim (indentation aside). The functions are not
 * run against the API.
 */

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Examples;

// #region imports
use DateTime;
use KrestonBulmar\FakturiraneBg\Exception\ApiException;
use KrestonBulmar\FakturiraneBg\Exception\ConflictException;
use KrestonBulmar\FakturiraneBg\Exception\RateLimitException;
use KrestonBulmar\FakturiraneBg\Exception\TransportException;
use KrestonBulmar\FakturiraneBg\Exception\ValidationException;
use KrestonBulmar\FakturiraneBg\FakturiraneClient;
use KrestonBulmar\FakturiraneBg\Generated\Model;
use KrestonBulmar\FakturiraneBg\OperationKey;
use KrestonBulmar\FakturiraneBg\RetryPolicy;

// #endregion

/**
 * @return list<FakturiraneClient>
 */
function createClients(): array
{
    // #region createClients
    $client = new FakturiraneClient(token: (string) getenv('FAKTURIRANE_TOKEN'));

    $staging = new FakturiraneClient(
        token: (string) getenv('FAKTURIRANE_TOKEN'),
        baseUrl: 'https://staging.example.test',
        language: 'en',
    );
    // #endregion

    // #region configureTimeouts
    $patient = new FakturiraneClient(
        token: (string) getenv('FAKTURIRANE_TOKEN'),
        httpOptions: ['connect_timeout' => 5, 'timeout' => 300],
    );
    // #endregion

    return [$client, $staging, $patient];
}

function listCompanies(FakturiraneClient $client): void
{
    // #region listCompanies
    $companies = $client->companies()->companies(limit: 20, offset: 0);
    assert($companies instanceof Model\Companies200Response);

    foreach ($companies->getData() as $company) {
        echo $company->getId(), ' ', $company->getName(), ' ', $company->getBulstat(), PHP_EOL;
    }
    // #endregion
}

function listDocuments(FakturiraneClient $client, int $companyId): void
{
    // #region listDocuments
    $page = $client->documents()->documentsIndex(
        companyId: $companyId,
        direction: 'out',
        status: 'unpaid',
        date_from: new DateTime('2026-01-01'),
        order: '-invoice_date',
        limit: 50,
        offset: 0,
    );
    assert($page instanceof Model\DocumentsIndex200Response);

    echo $page->getCount(), PHP_EOL;

    foreach ($page->getData() as $row) {
        echo $row->getId(), ' ', $row->getInvoiceNumber(), ' ', $row->getCounterpartyName(), PHP_EOL;
    }
    // #endregion
}

function buildDocument(): Model\DocumentEditorSaveRequestDto
{
    // #region buildDocument
    $party = new Model\PartyDisplayInputDto([
        'name' => null, // null keeps the saved name of the company or counterparty
        'officeName' => null,
        'city' => null,
        'address' => null,
        'mol' => null,
    ]);

    $request = new Model\DocumentEditorSaveRequestDto([
        'expectedRevision' => null, // null for a new document
        'input' => new Model\DocumentSaveInputDto([
            'header' => new Model\DocumentHeaderInputDto([
                'type' => 1, // invoice
                'invoiceDate' => new DateTime('2026-10-30'),
                'supplierOfficeId' => 10,
                'recipientCompanyId' => 20,
                'recipientOfficeId' => 30,
                'attendDate' => null,
                'attendTo' => null,
                'paidDate' => null,
                'payment' => new Model\PaymentInputDto(['type' => 2, 'bankId' => null]),
                'notes' => null,
                'dealLocation' => null,
                'vatReasonId' => null,
                'noVatReasonId' => null,
                'relatedDocumentId' => null,
            ]),
            'supplierDisplay' => $party,
            'recipientDisplay' => $party,
            'lineMetadata' => [
                new Model\LineMetadataInputDto([
                    'key' => 'line_1',
                    'title' => 'Consulting services',
                    'type' => 1,
                    'unitId' => 1,
                    'catalogGoodId' => null,
                ]),
            ],
            'financial' => new Model\DocumentInputDto([
                'currency' => 'EUR',
                'vatPercent' => '20',
                'lines' => [
                    new Model\LineInputDto(['key' => 'line_1', 'quantity' => '1', 'unitPrice' => '100.00']),
                ],
            ]),
        ]),
    ]);
    // #endregion

    return $request;
}

function createDocument(FakturiraneClient $client, int $companyId, Model\DocumentEditorSaveRequestDto $request): void
{
    // #region createDocument
    $saved = $client->createDocument(companyId: $companyId, request: $request);

    echo $saved->getData()->getId(), PHP_EOL;
    echo $request->getOperationKey(), PHP_EOL; // generated, because the request had none
    // #endregion
}

function updateDocument(
    FakturiraneClient $client,
    int $companyId,
    int $documentId,
    Model\DocumentEditorSaveRequestDto $request,
): void {
    // #region updateDocument
    $request->setExpectedRevision(1);

    $client->updateDocument(companyId: $companyId, documentId: $documentId, request: $request);
    // #endregion
}

function createBatch(
    FakturiraneClient $client,
    int $companyId,
    Model\DocumentEditorSaveRequestDto $firstRequest,
    Model\DocumentEditorSaveRequestDto $secondRequest,
): void {
    // #region createBatch
    $batch = new Model\CreateDocumentBatchDto([
        'documents' => [
            new Model\DocumentBatchItemDto(['document' => $firstRequest, 'email' => 'billing@client-a.example']),
            new Model\DocumentBatchItemDto(['document' => $secondRequest, 'email' => null]), // counterparty address
        ],
        'send' => new Model\DocumentBatchSendDto(['types' => ['original']]),
    ]);

    $result = $client->createDocumentBatch(companyId: $companyId, batch: $batch);

    foreach ($result->getData()->getDocuments() as $item) {
        // created | replayed | failed | unknown | not_processed
        echo $item->getIndex(), ': ', $item->getStatus(), ' ', $item->getNumber(), PHP_EOL;

        if ($item->getStatus() === 'failed') {
            echo '  ', $item->getError()?->getErrorCode(), ': ', $item->getError()?->getError(), PHP_EOL;
        }

        echo '  email: ', $item->getDelivery()?->getStatus() ?? 'not sent', PHP_EOL;
    }
    // #endregion
}

function downloadExport(FakturiraneClient $client, int $companyId, int $documentId): void
{
    // #region downloadExport
    $file = $client->documents()->documentExport(companyId: $companyId, id: $documentId, format: 'pdf');
    assert($file instanceof \SplFileObject);

    copy($file->getPathname(), 'invoice.pdf');
    // #endregion
}

function handleErrors(FakturiraneClient $client, int $companyId, Model\DocumentEditorSaveRequestDto $request): void
{
    // #region handleErrors
    try {
        $client->createDocument($companyId, $request);
    } catch (ValidationException $e) {
        foreach ($e->errors as $error) {
            echo $error->field, ': ', $error->message, PHP_EOL;
        }
    } catch (ConflictException $e) {
        // The operation key was used with a different body, or the document has a newer revision.
    } catch (RateLimitException $e) {
        // Retries were exhausted or the wait was longer than the retry policy allows.
        echo 'Retry after ', $e->retryAfter, ' s', PHP_EOL;
    } catch (TransportException $e) {
        // No response: the document may or may not be saved. Send the same $request again,
        // it carries the same operation key.
        $client->createDocument($companyId, $request);
    } catch (ApiException $e) {
        echo $e->statusCode, ' ', $e->kind, ' ', $e->errorCode, ' ', $e->getMessage(), PHP_EOL;
        echo 'Quote this when asking for help: ', $e->traceReference, PHP_EOL;
    }
    // #endregion
}

function keepOperationKey(FakturiraneClient $client, int $companyId, Model\DocumentEditorSaveRequestDto $request): void
{
    // #region keepOperationKey
    $request->setOperationKey(OperationKey::generate()); // store it with your own record

    try {
        $client->createDocument($companyId, $request);
    } catch (TransportException $e) {
        // Later, or after a restart: the same body with the same key returns the saved document.
        $client->createDocument($companyId, $request);
    }
    // #endregion
}

/**
 * @return list<FakturiraneClient>
 */
function configureRetries(string $token): array
{
    // #region configureRetries
    $client = new FakturiraneClient(
        token: $token,
        retryPolicy: new RetryPolicy(maxAttempts: 5, maxTotalDelaySeconds: 60, defaultDelaySeconds: 2),
    );

    $noRetries = new FakturiraneClient(token: $token, retryPolicy: RetryPolicy::disabled());
    // #endregion

    return [$client, $noRetries];
}

function readRateLimit(FakturiraneClient $client, int $companyId): void
{
    // #region readRateLimit
    $client->documents()->documentsIndex($companyId);

    $rateLimit = $client->lastRateLimit(); // null until a response carried all RateLimit-* headers

    if ($rateLimit !== null && $rateLimit->remaining === 0) {
        sleep($rateLimit->resetSeconds);
    }
    // #endregion
}
