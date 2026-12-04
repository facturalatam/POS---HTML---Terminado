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
}
