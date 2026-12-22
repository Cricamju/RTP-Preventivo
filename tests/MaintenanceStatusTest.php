<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../helpers/semaforo_helper.php';

final class MaintenanceStatusTest extends TestCase
{
    public function testGspProfileRequiresTheModelFamilyShownInTheManual(): void
    {
        self::assertSame('masa', obtenerPerfilMantenimientoPHP('MASA BUS G12R')['id']);
        self::assertNull(obtenerPerfilMantenimientoPHP('MASA U18 FENIX D 2021'));
        self::assertNull(obtenerPerfilMantenimientoPHP('MASA U18 ARTICULADOS 2016'));
        self::assertNull(obtenerPerfilMantenimientoPHP('DINA MOYADA 2026'));
        self::assertNull(obtenerPerfilMantenimientoPHP('YUTONG ELECTRICO 2025'));
        self::assertSame('mercedes_torino', obtenerPerfilMantenimientoPHP('MERCEDES BENZ 1423/51 TORINO 2002')['id']);
        self::assertNull(obtenerPerfilMantenimientoPHP('MERCEDES BENZ OMC 1623/51 AL TORINO 2020'));
    }

    public function testMaintenanceThresholdsIncludeExactlyFiveHundredKilometers(): void
    {
        $profile = 'MASA BUS G12R';

        self::assertSame('amarillo', calcularSemaforoMantenimientoPHP(11500, $profile)['color']);
        self::assertSame('verde', calcularSemaforoMantenimientoPHP(11499, $profile)['color']);
        self::assertSame('amarillo', calcularSemaforoMantenimientoPHP(12500, $profile)['color']);
        self::assertSame('rojo', calcularSemaforoMantenimientoPHP(12501, $profile)['color']);
    }

    public function testMilestoneCombinesEveryDueLetter(): void
    {
        $status = calcularSemaforoMantenimientoPHP(35700, 'MASA BUS G12R');

        self::assertSame('amarillo', $status['color']);
        self::assertSame(36000, $status['metaKm']);
        self::assertSame('A + C', $status['servicioTexto']);
    }

    public function testUnknownOrUnsupportedModelsUseUnavailableStatus(): void
    {
        $status = calcularSemaforoMantenimientoPHP(28073.4, 'MASA U18 FENIX A 2017');

        self::assertFalse($status['disponible']);
        self::assertSame('gris', $status['color']);
        self::assertSame('Datos no disponibles o sin registrar', $status['texto']);
    }

    public function testVolvoProcityUsesTheUpdatedGspProfile(): void
    {
        $profile = obtenerPerfilMantenimientoPHP('VOLVO B7R PROCITY 2016');

        self::assertSame('procity', $profile['id']);
        self::assertSame('procity2016.pdf', $profile['manual']);
        self::assertSame(15000, $profile['servicios']['B']);
        self::assertSame('A + B', calcularSemaforoMantenimientoPHP(14700, 'VOLVO B7R PROCITY 2016')['servicioTexto']);
    }

    public function testOdometerCanBeUsedWhenNoMaintenanceRecordExists(): void
    {
        $accumulatedKm = calcularKmAcumuladoMantenimientoPHP(819684.18, null);
        $status = calcularSemaforoMantenimientoPHP(
            $accumulatedKm,
            'MERCEDES BENZ 1423/51 TORINO 2002'
        );

        self::assertSame(819684.18, $accumulatedKm);
        self::assertTrue($status['disponible']);
        self::assertNotSame('Datos no disponibles o sin registrar', $status['servicioTexto']);
    }

    public function testAccumulatedKilometersStillRejectAnOdometerLowerThanLastMaintenance(): void
    {
        self::assertNull(calcularKmAcumuladoMantenimientoPHP(12000, 12500));
    }

    public function testDocumentedGspExamplesMatchTheConfiguredIntervals(): void
    {
        $examples = [
            ['VOLVO CAIO ACCESS 2020', 14700, 'A + B'],
            ['VOLVO ARTICULADO', 44700, 'A + C'],
            ['VOLVO BIARTICULADO', 29700, 'A + B + D'],
            ['AYCO MERCEDES BENZ COSMOPOLITAN', 29700, 'A + C'],
            ['DINA LINNER 12', 59700, 'A + B + D'],
            ['MASA BUS G12R', 35700, 'A + C'],
            ['MERCEDES BENZ 1423/51 TORINO 2002', 14700, 'A + C'],
            ['VOLVO TORINO MARCOPOLO 2020', 14700, 'A + B'],
            ['YUTONG ZK6990HGQ 2023', 59700, 'A + B + D'],
            ['VOLVO B7R PROCITY 2016', 14700, 'A + B'],
        ];

        foreach ($examples as [$model, $km, $expectedLetters]) {
            $status = calcularSemaforoMantenimientoPHP($km, $model);
            self::assertSame($expectedLetters, $status['servicioTexto'], $model);
            self::assertSame('amarillo', $status['color'], $model);
        }
    }
}
