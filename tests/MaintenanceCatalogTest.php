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

    public function testCatalogGroupsMapToGspByExactKilometerIntervalAndScheduledCombination(): void
    {
        $groups = [
            ['letra' => 'A', 'kilometraje' => '10 000 Km'],
            ['letra' => 'B', 'kilometraje' => '15 000 Km'],
            ['letra' => 'C', 'kilometraje' => '20 000 Km'],
            ['letra' => 'D', 'kilometraje' => '25 000 Km'],
        ];
        $gspIntervals = ['A' => 5000, 'B' => 10000, 'C' => 15000, 'D' => 20000];
        $map = rtpMaintenanceCatalogLetterGspMap($groups, $gspIntervals);

        self::assertSame([
            'A' => ['B'],
            'B' => ['C'],
            'C' => ['D'],
        ], $map);
        self::assertSame(
            ['A', 'C'],
            rtpMaintenanceScheduledCatalogLetters($map, ['A', 'B', 'D'])
        );
    }

    public function testMercedesTorinoCatalogAIsNotMistakenForGspA(): void
    {
        $catalog = rtpMaintenanceCatalogForModel('MERCEDES BENZ 1423/51 TORINO 2002');
        $profile = obtenerPerfilMantenimientoPHP('MERCEDES BENZ 1423/51 TORINO 2002');
        $map = rtpMaintenanceCatalogLetterGspMap(
            $catalog['grupos'],
            $profile['servicios']
        );

        self::assertSame(['B'], $map['A']);
        self::assertSame(['A'], rtpMaintenanceScheduledCatalogLetters($map, ['A', 'B']));
        self::assertSame([], rtpMaintenanceScheduledCatalogLetters($map, ['A']));
        self::assertSame(['A'], rtpMaintenanceScheduledCatalogLetters($map, ['B']));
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
