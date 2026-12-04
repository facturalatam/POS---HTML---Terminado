<?php

namespace App\Services;

use App\Models\Venta;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class ApiDianService
{
    public function configurado(): bool
    {
        return filled(config('services.apidian.url')) && filled(config('services.apidian.token'));
    }

    // POST /api/ubl2.1/invoice (síncrono) o /api/ubl2.1/invoice/{testSetId} (set de pruebas)
    public function enviarFactura(array $factura, ?string $testSetId = null): array
    {
        $ruta = filled($testSetId) ? 'invoice/'.rawurlencode($testSetId) : 'invoice';

        return $this->enviar($ruta, $factura);
    }

    public function consultarZip(string $zipKey): array
    {
        return $this->enviar('status/zip/'.rawurlencode($zipKey), [], true);
    }

    public function urlDescarga(?string $nit, ?string $archivo): ?string
    {
        if (blank($archivo) || preg_match('#^https?://#i', $archivo)) {
            return $archivo ?: null;
        }

        if (blank($nit) || blank(config('services.apidian.url'))) {
            return null;
        }

        return $this->urlBase().'/api/download/'.$nit.'/'.$archivo;
    }

    public function interpretar(int $httpStatus, array $datos, bool $consultaZip = false): array
    {
        $valida = $this->buscarClave($datos, ['isvalid']);
        $codigo = $this->buscarClave($datos, ['statuscode']);
        $zipKey = $this->buscarClave($datos, ['zipkey', 'zip_key']);
        $errores = $this->buscarErrores($datos);

        $mensaje = $this->buscarClave($datos, ['message', 'statusdescription']);
        $mensaje = trim(implode(' ', array_filter([is_scalar($mensaje) ? (string) $mensaje : null, ...$errores])));

        $exito = $httpStatus >= 200 && $httpStatus < 300 && ($datos['success'] ?? true) !== false;

        if (! $exito) {
            $estado = Venta::ERROR;
        } elseif ($valida !== null) {
            $esValida = $valida === true || strtolower((string) $valida) === 'true';
            // IsValid false sin código ni errores en un ZIP: la DIAN aún lo está procesando
            $enProceso = ! $esValida && blank($codigo) && $errores === [] && ($zipKey !== null || $consultaZip);
            $estado = $esValida ? Venta::ACEPTADA : ($enProceso ? Venta::ENVIADA : Venta::RECHAZADA);
        } elseif ($zipKey !== null) {
            $estado = Venta::ENVIADA;
        } else {
            $estado = Venta::ERROR;
        }

        // Regla 90: la DIAN ya tiene un documento con ese CUFE (un envío anterior sí llegó)
        if ($estado === Venta::RECHAZADA && preg_match('/Regla:\s*90\b|procesado anteriormente/iu', $mensaje)) {
            $estado = Venta::ACEPTADA;
            $mensaje = 'La DIAN ya había recibido esta factura en un envío anterior. '.$mensaje;
        }

        if ($mensaje === '') {
            $mensaje = match (true) {
                ! $exito => "El API respondió con HTTP {$httpStatus}",
                $estado === Venta::ERROR => 'El API no devolvió el resultado de la DIAN (IsValid ni ZipKey).',
                default => 'Procesado',
            };
        }

        return [
            'estado' => $estado,
            'cufe' => $this->texto($this->buscarClave($datos, ['cufe', 'xmldocumentkey'])),
            'qr' => $this->texto($this->buscarClave($datos, ['qrstr', 'qr'])),
            'url_pdf' => $this->texto($this->buscarClave($datos, ['urlinvoicepdf'])),
            'url_xml' => $this->texto($this->buscarClave($datos, ['urlinvoicexml'])),
            'zip_key' => $this->texto($zipKey),
            'mensaje' => $mensaje,
            'http_status' => $httpStatus,
            'respuesta' => $datos,
        ];
    }

    protected function enviar(string $ruta, array $cuerpo, bool $consultaZip = false): array
    {
        if (! $this->configurado()) {
            return $this->fallo('Falta configurar APIDIAN_URL y APIDIAN_TOKEN en el .env del servidor.');
        }

        try {
            $respuesta = $this->cliente()->post($ruta, $cuerpo);
        } catch (ConnectionException $e) {
            return $this->fallo('No se pudo conectar con el API: '.$e->getMessage());
        }

        $datos = $respuesta->json();
        if (! is_array($datos)) {
            $datos = ['raw' => mb_substr($respuesta->body(), 0, 5000)];
        }

        return $this->interpretar($respuesta->status(), $datos, $consultaZip);
    }

    protected function cliente(): PendingRequest
    {
        return Http::baseUrl($this->urlBase().'/api/ubl2.1')
            ->withToken((string) config('services.apidian.token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout((int) config('services.apidian.timeout', 90));
    }

    protected function urlBase(): string
    {
        return rtrim((string) config('services.apidian.url'), '/');
    }

    protected function fallo(string $mensaje): array
    {
        return [
            'estado' => Venta::ERROR,
            'cufe' => null,
            'qr' => null,
            'url_pdf' => null,
            'url_xml' => null,
            'zip_key' => null,
            'mensaje' => $mensaje,
            'http_status' => null,
            'respuesta' => null,
        ];
    }

    // Busca una clave (sin importar mayúsculas) en cualquier nivel de la respuesta
    protected function buscarClave(mixed $datos, array $nombres): mixed
    {
        if (! is_array($datos)) {
            return null;
        }

        foreach ($datos as $clave => $valor) {
            if (in_array(strtolower((string) $clave), $nombres, true) && $valor !== null && ! is_array($valor) && $valor !== '') {
                return $valor;
            }
        }

        foreach ($datos as $valor) {
            $encontrado = $this->buscarClave($valor, $nombres);
            if ($encontrado !== null) {
                return $encontrado;
            }
        }

        return null;
    }

    // Mensajes de rechazo de la DIAN (ErrorMessage), SOAP Fault y errores de validación del API
    protected function buscarErrores(mixed $datos): array
    {
        if (! is_array($datos)) {
            return [];
        }

        $errores = [];
        foreach ($datos as $clave => $valor) {
            $clave = strtolower((string) $clave);
            if ($clave === '_attributes') {
                continue;
            }
            if (in_array($clave, ['errormessage', 'errormessagelist', 'errors', 'faultstring'], true)) {
                $errores = array_merge($errores, array_filter(Arr::flatten((array) $this->sinAtributos($valor)), fn ($e) => is_scalar($e) && $e !== ''));
            } elseif (is_array($valor)) {
                $errores = array_merge($errores, $this->buscarErrores($valor));
            }
        }

        return array_values(array_unique(array_map('strval', $errores)));
    }

    // Quita los atributos XML (por ejemplo, nil="true" de un nodo vacío)
    protected function sinAtributos(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }

        unset($valor['_attributes']);

        return array_map(fn ($v) => $this->sinAtributos($v), $valor);
    }

    protected function texto(mixed $valor): ?string
    {
        return $valor === null ? null : (string) $valor;
    }
}
