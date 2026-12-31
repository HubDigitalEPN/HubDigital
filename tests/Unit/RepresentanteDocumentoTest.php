<?php

declare(strict_types=1);

use Modules\GestionPrestamosRecepciones\Domain\Services\RepresentanteDocumento;

it('lee juntos el nombre y el cargo del mismo bloque documental', function (string $texto, string $cargo): void {
    expect(RepresentanteDocumento::leer($texto))->toBe(['nombre' => 'Ana María Pérez', 'cargo' => $cargo]);
})->with([
    ["Nombre del representante legal: Ana María Pérez\r\nCargo: Directora de Investigación\r\nInstitución: Ejemplo", 'Directora de Investigación'],
    ["Solicitud de: Ana María Pérez,\nRepresentante Legal de Consorcio Ejemplo", 'Representante Legal'],
    ["Señora Ingeniera\nAna María Pérez\nGERENTE GENERAL", 'GERENTE GENERAL'],
    ['Oficio 001 Señor Ingeniero Ana María Pérez GERENTE GENERAL EJEMPLO En su Despacho', 'GERENTE GENERAL'],
    ['Responsable técnico: Ana María Pérez', 'Responsable técnico'],
    ['Yo, Ana María Pérez, con número de pasaporte ABC123, en mi calidad de Procuradora Común, solicito la recepción.', 'Procuradora Común'],
    ["Ana María Pérez\nDirectora Ejecutiva", 'Directora Ejecutiva'],
]);

it('descarta emisores, transporte, empresas y personas ambiguas', function (string $texto): void {
    expect(RepresentanteDocumento::leer($texto))->toBeNull();
})->with([
    "Responsable de la movilización: José Díaz\nFirmado por: Juan Ruiz\nDIRECTOR ZONAL",
    'Solicitante: José Díaz, responsable de transporte',
    "Nombre: Juan Ruiz\nCargo: Director Zonal",
    "Atentamente,\nJuan Ruiz\nDIRECTOR ZONAL DEL MINISTERIO",
    "Gerente General: Empresa Ejemplo S.A.",
    "Representante legal: Ana Pérez\nRepresentante legal: Carlos Nieto",
]);
