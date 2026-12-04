<?php

namespace App\Services;

use App\Models\Venta;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class ApiDianService
{
    public const CONSULTA_EN_CURSO = 'en_curso';

    public const CONSULTA_TERMINADA = 'terminada';

    public const CONSULTA_ERROR = 'error';

    private const ESTADOS_TERMINADA = ['completed', 'complete', 'done', 'finished', 'success', 'succeeded', 'completado', 'completada', 'finalizado', 'finalizada', 'terminado', 'terminada'];

    private const ESTADOS_ERROR = ['failed', 'error', 'cancelled', 'canceled', 'expired', 'fallido', 'fallida', 'failure', 'timeout', 'aborted'];

    private const ESTADOS_EN_CURSO = ['pending', 'processing', 'running', 'queued', 'waiting', 'active', 'started', 'inprogress', 'pendiente', 'procesando', 'encurso', 'enproceso', 'encola'];

    private const LISTAS_DOCUMENTOS = ['documents', 'documentos', 'facturas', 'items', 'data', 'results'];

    // Bloques del adquiriente (la propia empresa): no se leen como datos del proveedor
    private const BLOQUES_RECEPTOR = ['receptor', 'adquiriente', 'adquirente', 'receiver', 'customer'];

    private const CAMPOS = [
        'nit' => ['nitemisor', 'emisornit', 'issuernit', 'sendernit', 'nit'],
        'proveedor' => ['nombreemisor', 'emisor', 'razonsocialemisor', 'emisornombre', 'issuername', 'sendername'],
        'tipo' => ['tipodocumento', 'tipo', 'documenttype', 'doctype'],
        'prefijo' => ['prefijo', 'prefix'],
        'numero' => ['numero', 'folio', 'number', 'documentnumber', 'numerodocumento'],
        'fecha' => ['fechaemision', 'fecha', 'issuedate', 'date'],
        'cufe' => ['cufe', 'cude', 'uuid', 'documentkey'],
        'total' => ['total', 'valortotal', 'totalamount', 'payableamount', 'valor'],
    ];

    public function configurado(): bool
    {
        return filled(config('services.apidian.url')) && filled(config('services.apidian.token'));
    }

    public function consultasConfiguradas(): bool
    {
        return filled(config('services.apidian.url')) && filled(config('services.apidian.api_key'));
    }

    // POST /api/scrape: inicia en el API la consulta asíncrona de los documentos recibidos
    public function consultarRecibidas(string $enlace, string $desde, string $hasta): array
    {
        if (! $this->consultasConfiguradas()) {
            return ['ok' => false, 'consulta' => null, 'mensaje' => $this->faltaClaveConsultas()];
        }

        $this->tiempoLimiteConsultas();

        try {
            $respuesta = $this->clienteConsultas()->post('scrape', [
                'url' => $enlace,
                'tipo' => 'Received',
                'fechaDesde' => $desde,
                'fechaHasta' => $hasta,
                'async' => true,
            ]);
        } catch (ConnectionException $e) {
            return ['ok' => false, 'consulta' => null, 'mensaje' => 'No se pudo conectar con el API: '.$e->getMessage()];
        }

        $datos = $this->datosRespuesta($respuesta);
        $id = $this->buscarClave($datos, ['jobid', 'job_id', 'id']);
        $ok = $respuesta->successful() && ($datos['success'] ?? true) !== false && is_scalar($id) && (string) $id !== '';

        return [
            'ok' => $ok,
            'consulta' => $ok ? (string) $id : null,
            'mensaje' => $ok ? null : $this->motivoConsulta($respuesta->status(), $datos),
        ];
    }

    // GET /api/jobs/{id}: estado y resultado de la consulta
    public function consultarTrabajo(string $id): array
    {
        if (! $this->consultasConfiguradas()) {
            return $this->resultadoConsulta(self::CONSULTA_ERROR, $this->faltaClaveConsultas());
        }

        $this->tiempoLimiteConsultas();

        try {
            $respuesta = $this->clienteConsultas()->get('jobs/'.rawurlencode($id));
        } catch (ConnectionException $e) {
            return $this->resultadoConsulta(self::CONSULTA_ERROR, 'No se pudo conectar con el API: '.$e->getMessage());
        }

        return $this->interpretarTrabajo($respuesta->status(), $this->datosRespuesta($respuesta));
    }

    public function interpretarTrabajo(int $httpStatus, array $datos): array
    {
        $documentos = $this->buscarDocumentos($datos);
        $general = $this->sinDocumentos($datos);
        $estadoJob = $this->buscarEstado($general);

        $exito = $httpStatus >= 200 && $httpStatus < 300 && ($datos['success'] ?? true) !== false;

        $estado = match (true) {
            ! $exito => self::CONSULTA_ERROR,
            $estadoJob === null => $documentos !== [] ? self::CONSULTA_TERMINADA : self::CONSULTA_ERROR,
            in_array($estadoJob, self::ESTADOS_TERMINADA, true) => self::CONSULTA_TERMINADA,
            in_array($estadoJob, self::ESTADOS_ERROR, true) => self::CONSULTA_ERROR,
            in_array($estadoJob, self::ESTADOS_EN_CURSO, true) => self::CONSULTA_EN_CURSO,
            default => $documentos !== [] ? self::CONSULTA_TERMINADA : self::CONSULTA_EN_CURSO,
        };

        // El job terminó, pero el resultado interno falló (por ejemplo, el enlace venció)
        if ($estado === self::CONSULTA_TERMINADA && $this->hayFallo($general)) {
            $estado = self::CONSULTA_ERROR;
        }

        if ($estado === self::CONSULTA_ERROR) {
            $mensaje = $exito && $estadoJob === null && ! $this->hayFallo($general)
                ? 'El API no devolvió el estado de la consulta ni los documentos.'
                : $this->motivoConsulta($httpStatus, $general, true);

            return $this->resultadoConsulta($estado, $mensaje, [], 0, $datos);
        }

        if ($estado === self::CONSULTA_EN_CURSO) {
            return $this->resultadoConsulta($estado, null, [], 0, $datos);
        }

        $facturas = [];
        $total = 0;
        foreach ($documentos as $documento) {
            $factura = $this->normalizarDocumento($documento);
            if ($factura['suma']) {
                $total += $factura['centavos'];
            }
            unset($factura['centavos']);
            $facturas[] = $factura;
        }

        return $this->resultadoConsulta($estado, null, $facturas, $total, $datos);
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

    protected function clienteConsultas(): PendingRequest
    {
        return Http::baseUrl($this->urlBase().'/api')
            ->withHeaders(['X-Api-Key' => (string) config('services.apidian.api_key')])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(30);
    }

    // La consulta puede esperar 40 s (conexión + respuesta): más que el max_execution_time de PHP
    protected function tiempoLimiteConsultas(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(60);
        }
    }

    protected function datosRespuesta(Response $respuesta): array
    {
        $datos = $respuesta->json();

        return is_array($datos) ? $datos : ['raw' => mb_substr($respuesta->body(), 0, 5000)];
    }

    protected function faltaClaveConsultas(): string
    {
        return 'Falta configurar APIDIAN_URL y APIDIAN_API_KEY en el .env del servidor.';
    }

    protected function resultadoConsulta(string $estado, ?string $mensaje, array $facturas = [], int $total = 0, ?array $respuesta = null): array
    {
        return [
            'estado' => $estado,
            'mensaje' => $mensaje,
            'facturas' => $facturas,
            'total' => $this->decimales($total),
            'respuesta' => $respuesta,
        ];
    }

    protected function motivoConsulta(int $httpStatus, array $datos, bool $trabajo = false): string
    {
        if (in_array($httpStatus, [401, 403], true)) {
            return 'El API rechazó la clave APIDIAN_API_KEY. Revise que en el .env del servidor esté la XML_QUERY_API_KEY del API.';
        }

        if ($trabajo && $httpStatus === 404) {
            return 'La consulta ya no está disponible en el API. Consulte de nuevo.';
        }

        $textos = [];
        foreach (['message', 'mensaje', 'error', 'detail', 'reason'] as $nombre) {
            $valor = $this->buscarClave($datos, [$nombre]);
            if (is_string($valor) && trim($valor) !== '') {
                $textos[] = trim($valor);
            }
        }
        $detalle = trim(implode(' ', array_unique([...$textos, ...$this->buscarErrores($datos)])));

        if (preg_match('/token|expir|venc|caduc|sesi[oó]n/iu', $detalle)) {
            return 'El enlace de la DIAN venció o no es válido. Pida uno nuevo en el portal de la DIAN (llega al correo de la empresa) y péguelo en Configuración. Detalle: '.$detalle;
        }

        $inicio = $httpStatus >= 200 && $httpStatus < 300 ? 'La consulta en la DIAN falló' : "El API respondió con HTTP {$httpStatus}";

        return $detalle === '' ? $inicio.'.' : $inicio.': '.$detalle;
    }

    // La lista de documentos por su nombre (documents, data…), aunque venga vacía; si no está, la primera lista con forma de documento
    protected function buscarDocumentos(array $datos): array
    {
        $vacia = false;
        $documentos = $this->listaConNombre($datos, $vacia);

        return $documentos !== [] || $vacia ? $documentos : $this->listaConDocumentos($datos);
    }

    protected function listaConNombre(array $datos, bool &$vacia): array
    {
        foreach ($datos as $clave => $valor) {
            if (! is_array($valor) || ! in_array($this->clave($clave), self::LISTAS_DOCUMENTOS, true)) {
                continue;
            }
            if ($valor === []) {
                $vacia = true;
            } elseif ($this->esListaDeDocumentos($valor)) {
                return array_values(array_filter($valor, 'is_array'));
            }
        }

        // Solo baja por objetos: no confunde las líneas (items) de una factura con la lista
        foreach ($datos as $clave => $valor) {
            if (is_array($valor) && $valor !== [] && ! array_is_list($valor) && ! $this->esClaveDeErrores($clave)) {
                $encontrados = $this->listaConNombre($valor, $vacia);
                if ($encontrados !== []) {
                    return $encontrados;
                }
            }
        }

        return [];
    }

    protected function listaConDocumentos(array $datos): array
    {
        if ($this->esListaDeDocumentos($datos) && $this->pareceDocumento($datos[0])) {
            return array_values(array_filter($datos, 'is_array'));
        }

        foreach ($datos as $clave => $valor) {
            if (is_array($valor) && ! $this->esClaveDeErrores($clave)) {
                $encontrados = $this->listaConDocumentos($valor);
                if ($encontrados !== []) {
                    return $encontrados;
                }
            }
        }

        return [];
    }

    protected function esListaDeDocumentos(array $valor): bool
    {
        return $valor !== [] && array_is_list($valor) && is_array($valor[0]) && $valor[0] !== [] && ! array_is_list($valor[0]);
    }

    protected function pareceDocumento(array $valor): bool
    {
        $nombres = [...self::CAMPOS['cufe'], ...self::CAMPOS['nit'], ...self::CAMPOS['total'], ...self::CAMPOS['numero']];

        return array_intersect(array_map(fn ($clave) => $this->clave($clave), array_keys($valor)), $nombres) !== [];
    }

    protected function clave(int|string $clave): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $clave));
    }

    // Estado del job: el primer status/state/estado que no sea un código numérico
    protected function buscarEstado(array $datos): ?string
    {
        foreach ($datos as $clave => $valor) {
            if (in_array($this->clave($clave), ['status', 'state', 'estado'], true) && is_scalar($valor) && ! is_bool($valor) && ! is_numeric($valor) && trim((string) $valor) !== '') {
                return $this->clave($valor);
            }
        }

        foreach ($datos as $valor) {
            if (is_array($valor)) {
                $estado = $this->buscarEstado($valor);
                if ($estado !== null) {
                    return $estado;
                }
            }
        }

        return null;
    }

    protected function hayFallo(array $datos): bool
    {
        foreach ($datos as $clave => $valor) {
            if ($this->clave($clave) === 'success' && ($valor === false || $valor === 'false')) {
                return true;
            }
            if (is_array($valor) && $this->hayFallo($valor)) {
                return true;
            }
        }

        return false;
    }

    protected function esClaveDeErrores(int|string $clave): bool
    {
        return in_array(strtolower((string) $clave), ['_attributes', 'errors', 'errormessage', 'errormessagelist'], true);
    }

    // La respuesta sin las listas de documentos, para no confundir su status con el del job
    protected function sinDocumentos(array $datos): array
    {
        $resultado = [];
        foreach ($datos as $clave => $valor) {
            if (is_array($valor) && $this->esListaDeDocumentos($valor) && ! $this->esClaveDeErrores($clave)) {
                continue;
            }
            $resultado[$clave] = is_array($valor) ? $this->sinDocumentos($valor) : $valor;
        }

        return $resultado;
    }

    protected function normalizarDocumento(array $documento): array
    {
        $numero = $this->texto($this->campo($documento, self::CAMPOS['numero']));
        $prefijo = $this->texto($this->campo($documento, self::CAMPOS['prefijo']));
        if (filled($prefijo) && filled($numero) && ! str_starts_with(strtoupper($numero), strtoupper($prefijo))) {
            $numero = $prefijo.$numero;
        }

        $tipo = $this->texto($this->campo($documento, self::CAMPOS['tipo']));
        if ($tipo !== null && in_array($this->clave($tipo), ['received', 'recibido', 'recibida', 'recibidos', 'sent', 'emitido'], true)) {
            $tipo = null;
        }
        $signo = $this->signoDocumento($tipo);

        $total = $this->campo($documento, self::CAMPOS['total']);
        $centavos = $total === null ? 0 : $this->centavos($total);
        if ($signo < 0) {
            $centavos = -abs($centavos);
        }

        return [
            'nit' => $this->texto($this->campo($documento, self::CAMPOS['nit'])),
            'proveedor' => $this->texto($this->campo($documento, self::CAMPOS['proveedor'])),
            'tipo' => $tipo,
            'numero' => $numero,
            'fecha' => $this->fecha($this->campo($documento, self::CAMPOS['fecha'])),
            'cufe' => $this->texto($this->campo($documento, self::CAMPOS['cufe'])),
            'total' => $total === null ? null : $this->decimales($centavos),
            'suma' => $signo !== 0,
            'centavos' => $centavos,
        ];
    }

    // 1 factura o nota débito, -1 nota crédito, 0 otros documentos (eventos, nómina…) que no van al total
    protected function signoDocumento(?string $tipo): int
    {
        if ($tipo === null || trim($tipo) === '') {
            return 1;
        }

        $tipo = mb_strtolower(trim($tipo));

        return match (true) {
            $tipo === '91' || (bool) preg_match('/nota.*cr[eé]dito|credit\s*note/u', $tipo) => -1,
            $tipo === '92' || (bool) preg_match('/nota.*d[eé]bito|debit\s*note/u', $tipo) => 1,
            in_array(ltrim($tipo, '0'), ['1', '2', '3', '4'], true) || (bool) preg_match('/factura|invoice/u', $tipo) => 1,
            default => 0,
        };
    }

    // Busca primero en el nivel del documento, en el orden de los nombres, y luego en los niveles internos
    protected function campo(array $documento, array $nombres): mixed
    {
        $claves = [];
        foreach ($documento as $clave => $valor) {
            $claves[$this->clave($clave)] ??= $valor;
        }

        foreach ($nombres as $nombre) {
            $valor = $claves[$nombre] ?? null;
            if (is_scalar($valor) && $valor !== '') {
                return $valor;
            }
        }

        foreach ($documento as $clave => $valor) {
            if (is_array($valor) && ! in_array($this->clave($clave), self::BLOQUES_RECEPTOR, true)) {
                $encontrado = $this->campo($valor, $nombres);
                if ($encontrado !== null) {
                    return $encontrado;
                }
            }
        }

        return null;
    }

    protected function fecha(mixed $valor): CarbonInterface|string|null
    {
        if (! is_scalar($valor) || trim((string) $valor) === '') {
            return null;
        }

        $texto = trim((string) $valor);

        try {
            // 04/12/2026 y 04/12/2026 10:30:00 son día/mes/año
            if (preg_match('#^(\d{1,2}/\d{1,2}/\d{4})(?:[ T](\d{1,2}:\d{2}(?::\d{2})?))?$#', $texto, $partes)) {
                $hora = $partes[2] ?? '';
                $formato = match (substr_count($hora, ':')) {
                    0 => '!d/m/Y',
                    1 => '!d/m/Y H:i',
                    default => '!d/m/Y H:i:s',
                };

                return Carbon::createFromFormat($formato, trim($partes[1].' '.$hora));
            }

            return Carbon::parse($texto);
        } catch (Throwable) {
            return $texto;
        }
    }

    // Acepta 1.234.567,89 · 1,234,567.89 · $ 39.270 · 1234567.89
    protected function centavos(mixed $valor): int
    {
        if (is_int($valor)) {
            return $valor * 100;
        }

        if (is_float($valor)) {
            return (int) round($valor * 100);
        }

        $texto = preg_replace('/[^\d.,\-]/', '', (string) $valor);
        $negativo = str_starts_with($texto, '-');
        $texto = str_replace('-', '', $texto);

        $punto = strrpos($texto, '.');
        $coma = strrpos($texto, ',');

        if ($punto !== false && $coma !== false) {
            $decimal = $punto > $coma ? '.' : ',';
        } elseif ($punto !== false || $coma !== false) {
            $separador = $punto !== false ? '.' : ',';
            $partes = explode($separador, $texto);
            // Un separador seguido de exactamente 3 dígitos es de miles
            $decimal = count($partes) === 2 && strlen($partes[1]) !== 3 ? $separador : null;
        } else {
            $decimal = null;
        }

        if ($decimal === null) {
            $entero = str_replace(['.', ','], '', $texto);
            $fraccion = '';
        } else {
            $posicion = strrpos($texto, $decimal);
            $entero = str_replace(['.', ','], '', substr($texto, 0, $posicion));
            $fraccion = substr($texto, $posicion + 1);
        }

        $centavos = (int) $entero * 100 + (int) str_pad(substr($fraccion, 0, 2), 2, '0');
        if ((int) substr($fraccion, 2, 1) >= 5) {
            $centavos++;
        }

        return $negativo ? -$centavos : $centavos;
    }

    protected function decimales(int $centavos): string
    {
        $absoluto = abs($centavos);

        return ($centavos < 0 ? '-' : '').intdiv($absoluto, 100).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }
}
