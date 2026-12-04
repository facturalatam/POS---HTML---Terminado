<?php

namespace Tests\Unit;

use App\Models\Venta;
use App\Services\ApiDianService;
use PHPUnit\Framework\TestCase;

class ApiDianServiceTest extends TestCase
{
    public function test_documento_valido_queda_aceptado_con_cufe_y_enlaces(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'message' => 'Documento procesado',
            'ResponseDian' => ['Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'true',
                'StatusCode' => '00',
                'ErrorMessage' => ['string' => []],
            ]]]]],
            'cufe' => 'cufe-123',
            'QRStr' => 'NumFac: SETP990000001',
            'urlinvoicepdf' => 'FES-SETP990000001.pdf',
            'urlinvoicexml' => 'FES-SETP990000001.xml',
        ]);

        $this->assertSame(Venta::ACEPTADA, $resultado['estado']);
        $this->assertSame('cufe-123', $resultado['cufe']);
        $this->assertSame('NumFac: SETP990000001', $resultado['qr']);
        $this->assertSame('FES-SETP990000001.pdf', $resultado['url_pdf']);
        $this->assertSame('Documento procesado', $resultado['mensaje']);
    }

    public function test_rechazo_de_la_dian_guarda_el_motivo(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'ResponseDian' => ['Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'false',
                'StatusCode' => '99',
                'StatusDescription' => 'Validación contiene errores en campos mandatorios.',
                'ErrorMessage' => ['string' => ['Regla: FAD06, Rechazo: Número de factura fuera de rango']],
            ]]]]],
        ]);

        $this->assertSame(Venta::RECHAZADA, $resultado['estado']);
        $this->assertStringContainsString('FAD06', $resultado['mensaje']);
    }

    public function test_set_de_pruebas_queda_enviado_con_zipkey(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'message' => 'Documento enviado al set de pruebas',
            'ResponseDian' => ['Envelope' => ['Body' => ['SendTestSetAsyncResponse' => ['SendTestSetAsyncResult' => [
                'ErrorMessageList' => [],
                'ZipKey' => 'zip-456',
            ]]]]],
        ]);

        $this->assertSame(Venta::ENVIADA, $resultado['estado']);
        $this->assertSame('zip-456', $resultado['zip_key']);
    }

    public function test_zip_en_proceso_sigue_enviado(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'ResponseDian' => ['Envelope' => ['Body' => ['GetStatusZipResponse' => ['GetStatusZipResult' => ['DianResponse' => [
                'IsValid' => 'false',
                'StatusCode' => '',
                'StatusDescription' => 'Batch en proceso de validación.',
            ]]]]]],
        ], true);

        $this->assertSame(Venta::ENVIADA, $resultado['estado']);
    }

    public function test_zip_en_proceso_con_error_message_nil_sigue_enviado(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'ResponseDian' => ['Envelope' => ['Body' => ['GetStatusZipResponse' => ['GetStatusZipResult' => ['DianResponse' => [
                'ErrorMessage' => ['_attributes' => ['nil' => 'true']],
                'IsValid' => 'false',
                'StatusCode' => '',
                'StatusDescription' => 'Batch en proceso de validación.',
            ]]]]]],
        ], true);

        $this->assertSame(Venta::ENVIADA, $resultado['estado']);
        $this->assertSame('Batch en proceso de validación.', $resultado['mensaje']);
    }

    public function test_documento_procesado_anteriormente_queda_aceptado_con_cufe(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'ResponseDian' => ['Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'false',
                'StatusCode' => '99',
                'StatusDescription' => 'Validación contiene errores en campos mandatorios.',
                'ErrorMessage' => ['string' => ["Regla: 90, Rechazo: Documento con CUFE 'cufe-123' procesado anteriormente."]],
            ]]]]],
            'cufe' => 'cufe-123',
        ]);

        $this->assertSame(Venta::ACEPTADA, $resultado['estado']);
        $this->assertSame('cufe-123', $resultado['cufe']);
        $this->assertStringContainsString('Regla: 90', $resultado['mensaje']);
    }

    public function test_envio_sincrono_no_valido_sin_zipkey_queda_rechazado(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'ResponseDian' => ['Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'false',
                'StatusCode' => '',
                'StatusDescription' => 'Documento no procesado.',
            ]]]]],
        ]);

        $this->assertSame(Venta::RECHAZADA, $resultado['estado']);
        $this->assertNull($resultado['zip_key']);
    }

    public function test_soap_fault_sin_isvalid_queda_en_error_con_el_motivo(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, [
            'success' => true,
            'ResponseDian' => ['Envelope' => ['Body' => ['Fault' => [
                'faultcode' => 's:Sender',
                'faultstring' => 'El software no está habilitado.',
            ]]]],
        ]);

        $this->assertSame(Venta::ERROR, $resultado['estado']);
        $this->assertStringContainsString('El software no está habilitado.', $resultado['mensaje']);
    }

    public function test_respuesta_no_json_queda_en_error(): void
    {
        $resultado = (new ApiDianService)->interpretar(200, ['raw' => '<html><body>Mantenimiento</body></html>']);

        $this->assertSame(Venta::ERROR, $resultado['estado']);
        $this->assertNotSame('', $resultado['mensaje']);
    }

    public function test_error_http_queda_en_error_con_mensaje(): void
    {
        $resultado = (new ApiDianService)->interpretar(422, [
            'message' => 'The given data was invalid.',
            'errors' => ['customer.email' => ['El campo email es obligatorio.']],
        ]);

        $this->assertSame(Venta::ERROR, $resultado['estado']);
        $this->assertStringContainsString('El campo email es obligatorio.', $resultado['mensaje']);
    }

    public function test_consulta_de_recibidas_en_proceso_sigue_en_curso(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['jobId' => 'job-1', 'status' => 'pending']);

        $this->assertSame(ApiDianService::CONSULTA_EN_CURSO, $resultado['estado']);
        $this->assertSame([], $resultado['facturas']);
    }

    public function test_consulta_de_recibidas_terminada_lee_la_lista_anidada(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, [
            'status' => 'done',
            'result' => ['documents' => [
                ['NitEmisor' => '900123456', 'NombreEmisor' => 'Proveedor Uno', 'Prefijo' => 'FV', 'Folio' => 'FV1001', 'FechaEmision' => '2026-11-03', 'CUFE' => 'cufe-1', 'Total' => '1.234.567,89', 'status' => 'pending'],
                ['issuerNit' => '800987654', 'issuerName' => 'Proveedor Dos', 'number' => '77', 'issueDate' => '15/11/2026', 'documentKey' => 'cufe-2', 'totalAmount' => '1,234,567.89'],
            ]],
        ]);

        $this->assertSame(ApiDianService::CONSULTA_TERMINADA, $resultado['estado']);
        $this->assertCount(2, $resultado['facturas']);

        $primera = $resultado['facturas'][0];
        $this->assertSame('900123456', $primera['nit']);
        $this->assertSame('Proveedor Uno', $primera['proveedor']);
        $this->assertSame('FV1001', $primera['numero']);
        $this->assertSame('2026-11-03', $primera['fecha']->format('Y-m-d'));
        $this->assertSame('cufe-1', $primera['cufe']);
        $this->assertSame('1234567.89', $primera['total']);

        $segunda = $resultado['facturas'][1];
        $this->assertSame('Proveedor Dos', $segunda['proveedor']);
        $this->assertSame('77', $segunda['numero']);
        $this->assertSame('2026-11-15', $segunda['fecha']->format('Y-m-d'));
        $this->assertSame('1234567.89', $segunda['total']);

        $this->assertSame('2469135.78', $resultado['total']);
    }

    public function test_fecha_con_hora_se_lee_como_dia_mes_anio(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'done', 'documents' => [
            ['nit' => '1', 'fecha' => '03/11/2026 10:30:00', 'total' => 1000],
            ['nit' => '2', 'fecha' => '15/11/2026 08:05', 'total' => 1000],
            ['nit' => '3', 'fecha' => '4/12/2026T7:15:20', 'total' => 1000],
        ]]);

        [$primera, $segunda, $tercera] = $resultado['facturas'];
        $this->assertSame('2026-11-03 10:30:00', $primera['fecha']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-15 08:05:00', $segunda['fecha']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 07:15:20', $tercera['fecha']->format('Y-m-d H:i:s'));
    }

    public function test_totales_en_formato_colombiano_e_ingles_se_suman_en_centavos(): void
    {
        $documentos = array_map(fn ($total) => ['nit' => '1', 'total' => $total], [
            '1.190.000,00',
            59500.5,
            '$ 39.270',
            '1,234.5',
            '0,10',
            1000,
        ]);

        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'completed', 'documents' => $documentos]);

        $this->assertSame(
            ['1190000.00', '59500.50', '39270.00', '1234.50', '0.10', '1000.00'],
            array_column($resultado['facturas'], 'total'),
        );
        $this->assertSame('1291005.10', $resultado['total']);
    }

    public function test_consulta_fallida_por_token_vencido_pide_un_enlace_nuevo(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'failed', 'error' => 'Token expirado']);

        $this->assertSame(ApiDianService::CONSULTA_ERROR, $resultado['estado']);
        $this->assertStringContainsString('El enlace de la DIAN venció o no es válido', $resultado['mensaje']);
        $this->assertStringContainsString('Token expirado', $resultado['mensaje']);
    }

    public function test_la_nota_credito_resta_y_los_otros_documentos_no_suman(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'completed', 'documents' => [
            ['nit' => '1', 'tipoDocumento' => 'Factura electrónica', 'total' => '100.000'],
            ['nit' => '1', 'tipoDocumento' => 'Nota crédito electrónica', 'total' => '40.000'],
            ['nit' => '1', 'tipoDocumento' => 'Application response', 'total' => '5.000'],
        ]]);

        $this->assertSame(['100000.00', '-40000.00', '5000.00'], array_column($resultado['facturas'], 'total'));
        $this->assertSame([true, true, false], array_column($resultado['facturas'], 'suma'));
        $this->assertSame('Nota crédito electrónica', $resultado['facturas'][1]['tipo']);
        $this->assertSame('60000.00', $resultado['total']);

        $porCodigo = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'completed', 'documents' => [
            ['nit' => '1', 'tipo' => '01', 'total' => 100000],
            ['nit' => '1', 'tipo' => '91', 'total' => 40000],
            ['nit' => '1', 'tipo' => '92', 'total' => 1000],
        ]]);

        $this->assertSame('61000.00', $porCodigo['total']);
    }

    public function test_resultado_interno_fallido_es_un_error_y_no_una_lista_vacia(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, [
            'status' => 'completed',
            'result' => ['success' => false, 'message' => 'Token expirado'],
        ]);

        $this->assertSame(ApiDianService::CONSULTA_ERROR, $resultado['estado']);
        $this->assertStringContainsString('El enlace de la DIAN venció', $resultado['mensaje']);
    }

    public function test_la_lista_de_documentos_vacia_no_toma_otras_listas(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, [
            'status' => 'completed',
            'result' => ['documents' => [], 'logs' => [['paso' => 'login', 'total' => '5']]],
        ]);

        $this->assertSame(ApiDianService::CONSULTA_TERMINADA, $resultado['estado']);
        $this->assertSame([], $resultado['facturas']);
        $this->assertSame('0.00', $resultado['total']);
    }

    public function test_el_estado_numerico_se_ignora_y_se_aceptan_estados_en_espanol(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, [
            'success' => true,
            'status' => 200,
            'data' => ['state' => 'completed', 'documents' => [['nit' => '1', 'total' => 1000]]],
        ]);

        $this->assertSame(ApiDianService::CONSULTA_TERMINADA, $resultado['estado']);
        $this->assertSame('1000.00', $resultado['total']);

        $api = new ApiDianService;
        $this->assertSame(ApiDianService::CONSULTA_TERMINADA, $api->interpretarTrabajo(200, ['estado' => 'Finalizado', 'documentos' => []])['estado']);
        $this->assertSame(ApiDianService::CONSULTA_ERROR, $api->interpretarTrabajo(200, ['estado' => 'fallido', 'mensaje' => 'Sin acceso'])['estado']);
        $this->assertSame(ApiDianService::CONSULTA_ERROR, $api->interpretarTrabajo(200, ['status' => 'timeout'])['estado']);
        $this->assertSame(ApiDianService::CONSULTA_EN_CURSO, $api->interpretarTrabajo(200, ['status' => 'in_progress'])['estado']);
        $this->assertSame(ApiDianService::CONSULTA_TERMINADA, $api->interpretarTrabajo(200, ['status' => 'ok', 'documents' => [['nit' => '1', 'total' => 1]]])['estado']);
    }

    public function test_claves_con_guion_bajo_y_el_nit_del_emisor_y_no_del_receptor(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(200, ['status' => 'completed', 'documents' => [[
            'numero_documento' => 'FV9',
            'fecha_emision' => '2026-11-03',
            'nombre_emisor' => 'Proveedor Tres',
            'valor_total' => '1.190.000,00',
            'receptor' => ['nit' => '900111222'],
            'emisor_datos' => ['nit' => '800555444'],
        ]]]);

        $factura = $resultado['facturas'][0];
        $this->assertSame('FV9', $factura['numero']);
        $this->assertSame('2026-11-03', $factura['fecha']->format('Y-m-d'));
        $this->assertSame('Proveedor Tres', $factura['proveedor']);
        $this->assertSame('1190000.00', $factura['total']);
        $this->assertSame('800555444', $factura['nit']);
        $this->assertSame('1190000.00', $resultado['total']);
    }

    public function test_consulta_con_clave_rechazada_explica_el_motivo(): void
    {
        $resultado = (new ApiDianService)->interpretarTrabajo(401, ['message' => 'Unauthorized']);

        $this->assertSame(ApiDianService::CONSULTA_ERROR, $resultado['estado']);
        $this->assertStringContainsString('APIDIAN_API_KEY', $resultado['mensaje']);
    }
}
