<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../helpers/mantenimiento_catalogo.php';

final class MaintenanceCatalogTest extends TestCase
{
    public function testCosmopolitanUsesExcelGroupsInBlankRowOrder(): void
    {
        $catalog = rtpMaintenanceCatalogForModel('Mercedes Benz Cosmopolitan 2016');

        self::assertTrue($catalog['disponible']);
        self::assertSame('cosmopolitan', $catalog['clave']);
        self::assertSame(range('A', 'J'), array_column($catalog['grupos'], 'letra'));
        self::assertSame('10 000 Km', $catalog['grupos'][0]['kilometraje']);
        self::assertSame('3806101', $catalog['grupos'][0]['items'][0]['folio']);
    }

    public function testMissingModelSheetIsNotReplacedByAnotherModel(): void
    {
        $catalog = rtpMaintenanceCatalogForModel('MASA U18 FENIX A 2017');

        self::assertFalse($catalog['disponible']);
        self::assertSame([], $catalog['grupos']);
    }

    public function testSubmittedPartIdsResolveToServerCatalogRows(): void
    {
        $parts = rtpResolveMaintenanceSelections('COSMOPOLITAN', ['A:0', 'C:0']);

        self::assertSame(['A:0', 'C:0'], array_column($parts, 'selection_id'));
        self::assertSame(['A', 'C'], array_column($parts, 'letra'));
        self::assertSame('3806101', $parts[0]['folio']);
        self::assertSame('30 000 Km', $parts[1]['kilometraje']);
    }

    public function testUnknownOrMalformedPartIdsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        rtpResolveMaintenanceSelections('COSMOPOLITAN', ['Z:0']);
    }

    public function testNestedPartIdsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        rtpResolveMaintenanceSelections('COSMOPOLITAN', [['A:0']]);
    }
}
