<?php

namespace App\Models;

use App\Services\ApiDianService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    public const PENDIENTE = 'pendiente';

    public const ENVIADA = 'enviada';

    public const ACEPTADA = 'aceptada';

    public const RECHAZADA = 'rechazada';

    public const ERROR = 'error';

    public const ESTADOS = [
        self::PENDIENTE => 'Pendiente',
        self::ENVIADA => 'Enviada',
        self::ACEPTADA => 'Aceptada',
        self::RECHAZADA => 'Rechazada',
        self::ERROR => 'Error',
    ];

    protected $table = 'ventas';

    protected $fillable = [
        'usuario_id',
        'caja_id',
        'cliente_id',
        'medio_pago_id',
        'prefijo',
        'numero',
        'resolucion',
        'fecha',
        'subtotal',
        'iva',
        'total',
        'recibido',
        'cambio',
        'estado',
        'cufe',
        'zip_key',
        'qr',
        'url_pdf',
        'url_xml',
        'mensaje',
        'solicitud',
        'respuesta',
        'intentos',
        'enviada_en',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'fecha' => 'datetime',
            'subtotal' => 'decimal:2',
            'iva' => 'decimal:2',
            'total' => 'decimal:2',
            'recibido' => 'decimal:2',
            'cambio' => 'decimal:2',
            'solicitud' => 'array',
            'respuesta' => 'array',
            'intentos' => 'integer',
            'enviada_en' => 'datetime',
        ];
    }

    public function cajero(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function medioPago(): BelongsTo
    {
        return $this->belongsTo(MedioPago::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class);
    }

    protected function numeroCompleto(): Attribute
    {
        return Attribute::get(fn () => $this->prefijo.$this->numero);
    }

    public function textoEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? ucfirst((string) $this->estado);
    }

    public function puedeReenviarse(): bool
    {
        if (in_array($this->estado, [self::RECHAZADA, self::ERROR], true)) {
            return true;
        }

        return $this->estado === self::PENDIENTE && ! $this->enEnvio();
    }

    // Pendiente y dentro del tiempo de espera del API: hay un envío en curso
    public function enEnvio(): bool
    {
        $inicio = $this->enviada_en ?? $this->created_at;
        $espera = (int) config('services.apidian.timeout', 90) + 30;

        return $this->estado === self::PENDIENTE && $inicio !== null && $inicio->gt(now()->subSeconds($espera));
    }

    public function enlacePdf(): ?string
    {
        return app(ApiDianService::class)->urlDescarga(Configuracion::actual()->nit_emisor, $this->url_pdf);
    }

    public function enlaceXml(): ?string
    {
        return app(ApiDianService::class)->urlDescarga(Configuracion::actual()->nit_emisor, $this->url_xml);
    }

    public function puedeConsultarEstado(): bool
    {
        return filled($this->zip_key);
    }
}
