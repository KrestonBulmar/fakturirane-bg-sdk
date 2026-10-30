<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Tests;

use DateTime;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentEditorSaveRequestDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentHeaderInputDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\DocumentSaveInputDto;
use KrestonBulmar\FakturiraneBg\Generated\Model\PartyDisplayInputDto;

/**
 * A minimal document save request built from the generated models.
 */
final class Fixtures
{
    public static function saveRequest(): DocumentEditorSaveRequestDto
    {
        $party = new PartyDisplayInputDto([
            'name' => null,
            'officeName' => null,
            'city' => null,
            'address' => null,
            'mol' => null,
        ]);

        return new DocumentEditorSaveRequestDto([
            'expectedRevision' => null,
            'input' => new DocumentSaveInputDto([
                'lineMetadata' => [],
                'header' => new DocumentHeaderInputDto([
                    'type' => 1,
                    'invoiceDate' => new DateTime('2026-10-30'),
                ]),
                'supplierDisplay' => $party,
                'recipientDisplay' => $party,
                'financial' => null,
            ]),
        ]);
    }
}
